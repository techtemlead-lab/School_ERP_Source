<?php
if (!function_exists('landing_language')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/plans.php';
$cycle = is_string($_GET['billing'] ?? null) && isset(erp_billing_cycles()[$_GET['billing']]) ? $_GET['billing'] : 'monthly';
$cycles = erp_billing_cycles();
$cycleTooltips = [
    'monthly' => 'Pay month by month with standard subscription terms.',
    'quarterly' => 'Quarterly billing covers 3 months at standard monthly rate.',
    'yearly' => 'Yearly: pay for 10 months, get 12.',
];
?>
<section id="plans" class="section wrap">
  <div class="section-heading">
    <span class="eyebrow">A PLAN FOR YOUR SCHOOL</span>
    <h2>Clear plans.<br>Room to grow.</h2>
    <p>Prices in Bangladeshi taka for new subscriptions. Choose a billing period and discuss the right student capacity for your school.</p>
  </div>

  <nav class="billing-options" aria-label="<?= erp_e(landing_t('Billing period')) ?>">
    <?php foreach ($cycles as $key => $period): ?>
      <a
        class="btn <?= $cycle === $key ? '' : 'secondary' ?>"
        href="?<?= erp_e(http_build_query(['lang' => landing_language(), 'billing' => $key])) ?>#plans"
        <?= $cycle === $key ? 'aria-current="true"' : '' ?>
        data-tooltip="<?= erp_e(landing_t($cycleTooltips[$key])) ?>"
      ><?= erp_e($period['label']) ?></a>
    <?php endforeach; ?>
  </nav>

  <p class="billing-note">Yearly billing includes 12 months for the price of 10. Quarterly billing covers 3 months.</p>

  <div class="plan-grid">
    <?php foreach (erp_plans() as $name => $plan): ?>
      <article class="plan <?= $name === 'Standard' ? 'featured' : '' ?>">
        <?php if ($name === 'Standard'): ?>
          <span class="plan-label">A CONNECTED SCHOOL</span>
        <?php endif; ?>
        <small><?= erp_e($name === 'Basic' ? 'GET ORGANISED' : ($name === 'Standard' ? 'BRING THE TEAM TOGETHER' : 'DESIGN YOUR SETUP')) ?></small>
        <h3><?= erp_e($name) ?></h3>
        <strong class="price">৳<?= number_format(erp_plan_amount($name, $cycle)) ?></strong>
        <p class="plan-period"><?= erp_e($cycle === 'monthly' ? 'per month' : ($cycle === 'quarterly' ? 'per quarter' : 'per year')) ?></p>
        <p>
          <b><?= number_format($plan['students']) ?></b> <span>active students included</span>
          <button type="button" class="info-tip" aria-label="<?= erp_e(landing_t('Student capacity details')) ?>" data-tooltip="<?= erp_e(landing_t('Student allowances cover active enrolled students across included branches; archived history stays intact.')) ?>">?</button>
          <br>
          <b><?= $plan['branches'] ?></b> <span><?= $plan['branches'] === 1 ? 'branch included' : 'branches included' ?></span>
        </p>
        <ul>
          <?php foreach ($plan['features'] as $feature): ?>
            <li><?= erp_e($feature) ?></li>
          <?php endforeach; ?>
        </ul>
        <p>
          <strong>Initial connection fee</strong>
          <br>
          <span>Discuss with our team</span>
        </p>
        <a class="btn <?= $name === 'Standard' ? '' : 'secondary' ?>" href="/demo/?<?= erp_e(http_build_query(['plan' => $name, 'billing' => $cycle, 'lang' => landing_language()])) ?>#request">
          <span>Discuss this plan</span>
          <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </a>
      </article>
    <?php endforeach; ?>
  </div>

  <div class="plan-details">
    <h3>Included with every plan</h3>
    <p>Hosted access, a school website, separate school databases, scheduled backups, software updates through our tested release pipeline, and role-based portals.</p>
    <h3>Setup and additional costs</h3>
    <p>The initial connection fee is agreed before setup. Data cleanup, imports, onsite training, custom work, domains, SMS, WhatsApp, payment-provider charges and applicable taxes are quoted separately where needed. External services are enabled only after configuration and agreement.</p>
    <h3>More students or branches?</h3>
    <p>Tell us your required capacity for a custom proposal. Student allowances cover active enrolled students across the included branches; archived history is retained. A capacity change never deletes existing school records. Existing schools keep their agreed terms until a new proposal is accepted.</p>
    <p>Published prices are subscription guidance. The signed proposal confirms capacity, modules, support scope, connection fee, taxes and renewal terms. Requesting a demo creates no payment obligation.</p>
    <div class="actions">
      <a class="text-link" href="/demo/#request">
        <span>Request a custom proposal</span>
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
      <a class="text-link" href="/plans">
        <span>Compare all plan allowances</span>
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
    </div>
  </div>
</section>
