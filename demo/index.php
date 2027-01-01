<?php
require_once __DIR__ . '/../landing/layout.php';
require_once __DIR__ . '/../config/plans.php';
if (erp_is_demo()) {
    header('Location: ' . erp_primary_url() . '/demo/');
    exit;
}
if (erp_host() !== erp_primary_host()) {
    erp_stop(404, 'Not found.');
}
erp_session_start();
require_once __DIR__ . '/../config/csrf.php';
landing_header(
    'Explore the public demo',
    'Visit the fictional Bangladesh school website, enter admin, teacher and student portals, or request your own dedicated School ERP demo.',
    '/demo/'
);
$demo = erp_demo_url();
$flash = $_SESSION['demo_request_flash'] ?? null;
unset($_SESSION['demo_request_flash']);
$old = $_SESSION['demo_request_old'] ?? [];
unset($_SESSION['demo_request_old']);
?>
<main id="main">
  <section class="wrap demo-hero">
    <span class="eyebrow"><i></i><span>A SCHOOL YOU CAN EXPLORE</span></span>
    <h1>Meet your next<br><em>school workspace.</em></h1>
    <p>Explore Shapla Model School &amp; College, a fictional Bangladeshi school with sample students, teachers, routines and records. Every browser gets its own space to try things.</p>
    <div class="demo-summary">
      <span data-tooltip="<?= erp_e(landing_t('Open any portal directly without signing up')) ?>">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:4px;"><path d="M20 6 9 17l-5-5"/></svg>
        <span>No registration</span>
      </span>
      <span data-tooltip="<?= erp_e(landing_t('Your changes stay private to your own browser cookie')) ?>">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:4px;"><path d="M20 6 9 17l-5-5"/></svg>
        <span>Private browser sandbox</span>
      </span>
      <span class="dl-version-pill" data-tooltip="<?= erp_e(landing_t('Server worker resets expired demo databases at minute 00 every hour in Asia/Dhaka')) ?>">
        <span class="dl-version-dot" aria-hidden="true"></span>
        <span>Resets every clock hour</span>
      </span>
      <span data-tooltip="<?= erp_e(landing_t('Print sample A4 PDFs or export data before the hourly reset')) ?>">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:4px;"><path d="M20 6 9 17l-5-5"/></svg>
        <span>Print &amp; export allowed</span>
      </span>
    </div>
  </section>

  <section class="wrap portal-grid" aria-label="<?= erp_e(landing_t('Demo entry points')) ?>">
    <?php
    $portals = [
        ['01', 'School website', 'Explore notices, school information, admissions and the public website.', $demo . '/', 'Open school website'],
        ['02', 'Admin panel', 'Try student records, attendance, academics, fee workflows and website content.', $demo . '/admin/', 'Enter as demo admin'],
        ['03', 'Teacher panel', 'See the teacher profile, routines, homework and teaching workspace.', $demo . '/teacher/', 'Enter as demo teacher'],
        ['04', 'Student panel', 'See the student profile, attendance, fees, academic information and reports.', $demo . '/student/', 'Enter as demo student'],
    ];
    foreach ($portals as [$n, $title, $copy, $url, $cta]):
    ?>
      <article class="portal-card">
        <span class="feature-number"><?= erp_e($n) ?></span>
        <h2><?= erp_e($title) ?></h2>
        <p><?= erp_e($copy) ?></p>
        <a class="btn <?= $n === '02' ? '' : 'secondary' ?>" href="<?= erp_e($url) ?>" target="_blank" rel="noopener">
          <span><?= erp_e($cta) ?></span>
          <svg class="btn-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
        </a>
        <small><?= erp_e($url) ?></small>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="section wrap demo-rules">
    <div>
      <span class="eyebrow">YOUR DEMO, YOUR SPACE</span>
      <h2>Try it freely.<br>Know what resets.</h2>
      <p class="lead">ডেমোর সব তথ্য কাল্পনিক। নিজের আসল ব্যক্তিগত তথ্য ব্যবহার করবেন না।</p>
      <p>Admin, teacher and student portals opened in the same browser share your isolated school records. Other visitors cannot see your changes.</p>
    </div>
    <div class="rules-card">
      <h3>At 1:00, 2:00, 3:00… every hour</h3>
      <p>The scheduled server worker deletes expired demo databases and uploads at the start of each hour in <strong>Asia/Dhaka</strong>. The next session starts from clean sample records. The timer is never extended by input or activity.</p>
      <ul>
        <li>Export or print your records before the reset. Downloads you save on your device remain yours.</li>
        <li>Password changes and account/security settings are locked for all demo users.</li>
        <li>SMS and WhatsApp are simulated. Online payments and external integrations are disabled.</li>
        <li>Uploads: up to 2 MB each, 20 MB per sandbox. Use sample files only.</li>
        <li>Optional local form drafts expire with the same hour. If the browser is closed, they are removed when the demo is next opened.</li>
        <li>Opening a new browser creates a separate sandbox. Clearing cookies may lose access to your current sandbox.</li>
      </ul>
      <a class="text-link" href="/policy.php">
        <span>Read the demo &amp; data policy</span>
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
    </div>
  </section>

  <section id="request" class="request-section">
    <div class="wrap request-grid">
      <div>
        <span class="eyebrow">LET'S WALK THROUGH YOUR SCHOOL</span>
        <h2>Want a dedicated demo?</h2>
        <p>Tell us about your institution and the workflows you want to explore. Our team can review your request and arrange a walkthrough with a scope agreed for your school.</p>
        <div class="request-steps">
          <p><b>01</b><span>Share your school and priorities</span></p>
          <p><b>02</b><span>Discuss users, branches and workflows</span></p>
          <p><b>03</b><span>Agree a dedicated demo and next steps</span></p>
        </div>
        <p class="muted">This request is stored for the ERP team to review. A public demo reset does not delete it.</p>
      </div>

      <form action="/demo/request.php" method="post" class="request-form">
        <?php if ($flash): ?>
          <div class="form-notice <?= !empty($flash['ok']) ? 'success' : 'error' ?>" role="status"><?= erp_e($flash['message']) ?></div>
        <?php endif; ?>
        <?= csrf_field() ?>
        <div class="field-row">
          <label>Your name<input name="name" required maxlength="120" autocomplete="name" value="<?= erp_e($old['name'] ?? '') ?>"></label>
          <label>School / institution<input name="school" required maxlength="200" autocomplete="organization" value="<?= erp_e($old['school'] ?? '') ?>"></label>
        </div>
        <div class="field-row">
          <label>Email<input type="email" name="email" required maxlength="150" autocomplete="email" value="<?= erp_e($old['email'] ?? '') ?>"></label>
          <label>Phone<input type="tel" name="phone" required maxlength="30" autocomplete="tel" value="<?= erp_e($old['phone'] ?? '') ?>"></label>
        </div>
        <div class="field-row">
          <label>Approximate students<input name="students" type="number" min="1" max="100000" required value="<?= erp_e($old['students'] ?? '') ?>"></label>
          <label>Interested plan<select name="plan"><option value="">Help me choose</option><?php foreach (['Basic', 'Standard', 'Premium'] as $plan): ?><option value="<?= erp_e($plan) ?>" <?= ($old['plan'] ?? $_GET['plan'] ?? '') === $plan ? 'selected' : '' ?>><?= erp_e($plan) ?></option><?php endforeach; ?></select></label>
        </div>
        <label>Preferred billing period<select name="billing"><option value="">Help me choose</option><?php foreach (erp_billing_cycles() as $key => $period): ?><option value="<?= erp_e($key) ?>" <?= ($old['billing'] ?? $_GET['billing'] ?? '') === $key ? 'selected' : '' ?>><?= erp_e($period['label']) ?></option><?php endforeach; ?></select></label>
        <label><span>What would you like to explore?</span><textarea name="needs" maxlength="2000" rows="4" placeholder="<?= erp_e(landing_t('Admissions, fees, results, multiple branches, migration…')) ?>"><?= erp_e($old['needs'] ?? '') ?></textarea></label>
        <div class="honeypot" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <label class="consent"><input type="checkbox" name="consent" value="1" required> I agree to the <a href="/privacy.php">privacy policy</a> and allow the ERP team to contact me about this request.</label>
        <button class="btn" type="submit">
          <span>Request my dedicated demo</span>
          <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
        </button>
      </form>
    </div>
  </section>
</main>
<?php landing_footer(); ?>
