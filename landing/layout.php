<?php
if (PHP_SAPI !== 'cli' && str_ends_with(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/landing/layout.php')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/runtime.php';
require_once __DIR__ . '/i18n.php';

function landing_header(string $title, string $description, string $activeRoute = '/'): void
{
    header('Cache-Control: private, no-store');
    header('Vary: Cookie');
    $lang = landing_language();
    $normalizedRoute = '/' . trim((string) preg_replace('#/+#', '/', $activeRoute), '/');
    if ($normalizedRoute === '/index.php') {
        $normalizedRoute = '/';
    } elseif ($normalizedRoute === '/demo') {
        $normalizedRoute = '/demo/';
    }
    $navItems = [
        ['href' => '/features', 'label' => 'Features'],
        ['href' => '/plans', 'label' => 'Plans'],
        ['href' => '/why-us', 'label' => 'Why us'],
        ['href' => '/download', 'label' => 'Download app'],
        ['href' => '/demo/', 'label' => 'Demo guide'],
        ['href' => '/contact', 'label' => 'Contact'],
    ];
    ob_start('landing_translate_html');
    ?>
<!doctype html>
<html lang="<?= erp_e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= erp_e(landing_t($title)) ?> | School ERP by TechTeamLead</title>
<meta name="description" content="<?= erp_e(landing_t($description)) ?>">
<link rel="icon" type="image/svg+xml" href="/assets/erp-mark.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600;700&family=Noto+Sans+Bengali:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
<script src="/assets/erp-preferences.js?v=4"></script>
<link rel="stylesheet" href="/assets/erp-public.css?v=6">
<link rel="stylesheet" href="/assets/erp-themes.css?v=2">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
  <div class="wrap nav">
    <a class="brand" href="<?= erp_e(erp_primary_url()) ?>/"<?= $normalizedRoute === '/' ? ' aria-current="page"' : '' ?>>
      <img src="/assets/erp-mark.svg" width="38" height="38" alt="">
      <span>School<span class="brand-light">ERP</span><small>by TechTeamLead</small></span>
    </a>

    <nav id="site-nav-panel" class="site-nav" aria-label="<?= erp_e(landing_t('Main navigation')) ?>" data-open="false">
      <?php foreach ($navItems as $item):
          $isCurrent = $normalizedRoute === $item['href'];
      ?>
        <a href="<?= erp_e($item['href']) ?>"<?= $isCurrent ? ' class="is-active" aria-current="page"' : '' ?>><?= erp_e($item['label']) ?></a>
      <?php endforeach; ?>
      <a class="btn small nav-cta" href="/demo/#request">
        <span>Book a demo</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
      </a>
    </nav>

    <div class="header-tools">
      <div class="language-switch" aria-label="<?= erp_e(landing_t('Bangla & English')) ?>">
        <a lang="en" hreflang="en" href="<?= erp_e(landing_language_url('en')) ?>"<?= $lang === 'en' ? ' aria-current="true"' : '' ?> data-tooltip="<?= erp_e(landing_t('Switch language to English')) ?>">EN</a>
        <a lang="bn" hreflang="bn" href="<?= erp_e(landing_language_url('bn')) ?>"<?= $lang === 'bn' ? ' aria-current="true"' : '' ?> data-tooltip="<?= erp_e(landing_t('Switch language to Bangla')) ?>">বাংলা</a>
      </div>
      <button type="button" class="appearance-trigger" id="open-appearance" aria-haspopup="dialog" data-tooltip="<?= erp_e(landing_t('Customise colour theme, day/night mode and background')) ?>">
        <span class="appearance-dot" aria-hidden="true"></span>
        <span>Appearance</span>
      </button>
      <button type="button" class="mobile-nav-toggle" id="mobile-nav-toggle" aria-expanded="false" aria-controls="site-nav-panel" aria-label="<?= erp_e(landing_t('Toggle navigation menu')) ?>">
        <svg class="icon-menu" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/></svg>
        <svg class="icon-close" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6L6 18"/></svg>
      </button>
    </div>
  </div>
</header>

<dialog class="appearance-dialog" id="appearance-dialog" aria-labelledby="appearance-title">
  <div class="appearance-heading">
    <div>
      <span class="dialog-kicker">Appearance</span>
      <h2 id="appearance-title">Personalise your workspace</h2>
    </div>
    <button type="button" id="close-appearance" aria-label="<?= erp_e(landing_t('Done')) ?>">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6L6 18"/></svg>
    </button>
  </div>
  <p class="muted">Choose a comfortable look. Your preferences stay in this browser.</p>
  <fieldset>
    <legend>Appearance mode</legend>
    <div class="mode-options">
      <?php foreach (['day' => 'Day', 'night' => 'Night', 'system' => 'System'] as $key => $label): ?>
        <label><input type="radio" name="appearance_mode" value="<?= erp_e($key) ?>"><span><?= erp_e($label) ?></span></label>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <fieldset>
    <legend>Colour theme</legend>
    <div class="theme-options">
      <?php foreach (['forest' => 'Forest', 'ocean' => 'Ocean', 'cobalt' => 'Cobalt', 'royal' => 'Royal', 'amethyst' => 'Amethyst', 'orchid' => 'Orchid', 'rose' => 'Rose', 'coral' => 'Coral', 'amber' => 'Amber', 'olive' => 'Olive', 'bamboo' => 'Bamboo', 'lagoon' => 'Lagoon', 'slate' => 'Slate', 'cocoa' => 'Cocoa'] as $key => $label): ?>
        <button type="button" data-colour-theme="<?= erp_e($key) ?>" aria-pressed="false"><i aria-hidden="true"></i><span><?= erp_e($label) ?></span></button>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <label class="background-label" data-tooltip="<?= erp_e(landing_t('Select a subtle ambient or geometric page background')) ?>">
    <strong>Background</strong>
    <select id="background-theme">
      <?php foreach (['plain' => 'Plain', 'glow' => 'Soft glow', 'aurora' => 'Aurora', 'dawn' => 'Dawn', 'dusk' => 'Dusk', 'mesh' => 'Mesh', 'dots' => 'Dots', 'grid' => 'Grid', 'waves' => 'Waves', 'diagonal' => 'Diagonal', 'rings' => 'Rings', 'paper' => 'Paper', 'horizon' => 'Horizon', 'mosaic' => 'Mosaic'] as $key => $label): ?>
        <option value="<?= erp_e($key) ?>"><?= erp_e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="rotate-label">
    <input type="checkbox" id="rotate-themes">
    <span>Automatically rotate colour themes<small>Changes every 45 seconds while this page is visible.</small></span>
  </label>
  <p id="appearance-status" role="status" aria-live="polite"></p>
  <div class="appearance-actions">
    <button type="button" class="btn secondary small" id="reset-appearance">Reset appearance</button>
    <button type="button" class="btn small" id="done-appearance">Done</button>
  </div>
</dialog>
<?php
}

function landing_footer(): void
{
    ?>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div class="footer-brand">
      <a class="brand" href="/">
        <img src="/assets/erp-mark.svg" width="34" height="34" alt="">
        <span>School<span class="brand-light">ERP</span></span>
      </a>
      <p>Make room for better learning.<br>School operations, connected.</p>
    </div>
    <div>
      <strong class="footer-heading">Platform</strong>
      <a href="/">Home</a>
      <a href="/features">Features</a>
      <a href="/plans">Plans</a>
      <a href="/why-us">Why us</a>
      <a href="/download">Download app</a>
    </div>
    <div>
      <strong class="footer-heading">Demo &amp; Policies</strong>
      <a href="/demo/">Demo guide</a>
      <a href="/contact">Contact</a>
      <a href="/privacy.php">Privacy</a>
      <a href="/terms.php">Terms of use</a>
      <a href="/policy.php">Demo &amp; data policy</a>
    </div>
    <div>
      <strong class="footer-heading">Administration</strong>
      <a href="/master/">Superadmin login</a>
      <p>School staff sign in on their<br>own school's domain.</p>
    </div>
  </div>
  <div class="wrap footer-bottom">
    <span>&copy; <?= date('Y') ?> TechTeamLead. School ERP.</span>
    <span class="footer-meta"><span>Designed for Bangladesh</span><span>বাংলা &amp; English</span></span>
  </div>
</footer>
</body>
</html>
<?php
    ob_end_flush();
}
