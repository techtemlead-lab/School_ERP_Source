<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../config/app_release.php';

landing_header(
    'Download Apps',
    'Download official School ERP standalone apps for Android (APK) and Windows (Setup & Portable EXE) with release notes and requirements.',
    '/download'
);

$erpAppRel = erp_app_release_info();
$erpAppVer = (string) $erpAppRel['latest_version'];
$erpAppCode = (int) $erpAppRel['latest_version_code'];
$erpMinVer = (string) $erpAppRel['min_supported_version'];
$erpNotes = (string) $erpAppRel['release_notes'];
$erpApkUrl = (string) $erpAppRel['relative_downloads']['android'];
$erpWinSetupUrl = (string) $erpAppRel['relative_downloads']['windows_setup'];
$erpWinPortUrl = (string) $erpAppRel['relative_downloads']['windows_portable'];
?>
<main id="main">
  <section class="page-hero wrap">
    <div class="dl-head" style="margin-bottom:0;">
      <div>
        <span class="page-kicker">STANDALONE CLIENT APPS</span>
        <h1>Install School ERP on<br><em>Android &amp; Windows.</em></h1>
        <p class="lead">Connect directly to your institution's domain from mobile devices or school office computers with live sync, A4 print support, and built-in notifications.</p>
      </div>
      <div class="dl-version-pill" data-tooltip="<?= erp_e(landing_t('Minimum supported client version is enforced automatically by your school server.')) ?>">
        <span class="dl-version-dot" aria-hidden="true"></span>
        <span>Latest release</span>
        <strong>v<?= erp_e($erpAppVer) ?></strong>
      </div>
    </div>
  </section>

  <section class="section wrap" style="padding-top:16px;">
    <div class="dl-grid">
      <article class="dl-card dl-card--featured" style="--dl-delay:0ms">
        <div class="dl-card-top">
          <div class="dl-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <rect x="6" y="3" width="12" height="18" rx="2.5"></rect>
              <line x1="10" y1="17.5" x2="14" y2="17.5"></line>
            </svg>
          </div>
          <span class="dl-meta" data-tooltip="<?= erp_e(landing_t('Signed Android package ready for direct installation')) ?>">APK · 5.5 MB</span>
        </div>
        <h3>Android App (APK)</h3>
        <p>Fast native Android app with push notifications, offline attendance backup, dark mode and custom themes.</p>
        <div class="dl-req" data-tooltip="<?= erp_e(landing_t('Works on Android 7.0 Nougat or newer phones and tablets')) ?>">Android 7.0+ · Signed release</div>
        <div class="dl-action">
          <a class="btn dl-btn" href="<?= erp_e($erpApkUrl) ?>" download>
            <span>Download APK</span>
            <svg class="dl-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5"></path><path d="M5 20h14"></path></svg>
          </a>
        </div>
      </article>

      <article class="dl-card" style="--dl-delay:90ms">
        <div class="dl-card-top">
          <div class="dl-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="4" width="18" height="12" rx="2"></rect>
              <line x1="8" y1="20" x2="16" y2="20"></line>
              <line x1="12" y1="16" x2="12" y2="20"></line>
            </svg>
          </div>
          <span class="dl-meta" data-tooltip="<?= erp_e(landing_t('Standard Windows 64-bit desktop installer')) ?>">EXE · 97 MB</span>
        </div>
        <h3>Windows Installer (Setup)</h3>
        <p>Full desktop installation for Windows 10/11 (64-bit) with Start Menu &amp; Desktop shortcuts and A4 print support.</p>
        <div class="dl-req" data-tooltip="<?= erp_e(landing_t('Requires 64-bit Windows 10 or Windows 11')) ?>">Windows 10/11 · 64-bit</div>
        <div class="dl-action">
          <a class="btn dl-btn" href="<?= erp_e($erpWinSetupUrl) ?>" download>
            <span>Download Setup</span>
            <svg class="dl-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5"></path><path d="M5 20h14"></path></svg>
          </a>
        </div>
      </article>

      <article class="dl-card" style="--dl-delay:180ms">
        <div class="dl-card-top">
          <div class="dl-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 7a2 2 0 0 1 2-2h4l2 2h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2Z"></path>
              <path d="M12 11v5"></path>
              <path d="m9.5 13.5 2.5 2.5 2.5-2.5"></path>
            </svg>
          </div>
          <span class="dl-meta" data-tooltip="<?= erp_e(landing_t('Run from any folder or USB drive without installation')) ?>">Portable · 97 MB</span>
        </div>
        <h3>Windows Portable (.exe)</h3>
        <p>No installation required. Run directly on any Windows 10/11 PC from a folder or USB drive.</p>
        <div class="dl-req" data-tooltip="<?= erp_e(landing_t('No administrator installation required on office PCs')) ?>">No installation needed</div>
        <div class="dl-action">
          <a class="btn secondary dl-btn" href="<?= erp_e($erpWinPortUrl) ?>" download>
            <span>Download Portable</span>
            <svg class="dl-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5"></path><path d="M5 20h14"></path></svg>
          </a>
        </div>
      </article>
    </div>
  </section>

  <section class="section wrap" style="padding-top:16px;">
    <div class="why-grid">
      <div class="surface-card">
        <span class="eyebrow">RELEASE HIGHLIGHTS</span>
        <h2 style="font-size:1.65rem;margin-top:14px;">What changed in this release</h2>
        <p class="muted" style="margin-bottom:14px;">
          <span>Build code</span>
          <strong class="mono"><?= erp_e((string) $erpAppCode) ?></strong>
          · <span>Minimum supported version</span>
          <strong class="mono">v<?= erp_e($erpMinVer) ?></strong>
        </p>
        <?php
        $isBn = landing_language() === 'bn';
        $hasBnNotes = $erpNotes !== '' && preg_match('/[\x{0980}-\x{09FF}]/u', $erpNotes) === 1;
        $showRawNotes = $erpNotes !== '' && ($isBn || !$hasBnNotes);
        ?>
        <?php if ($showRawNotes): ?>
          <p style="margin-bottom:0;"><?= erp_e($erpNotes) ?></p>
        <?php else: ?>
          <p style="margin-bottom:0;">Includes responsive mobile header alignment, multi-child switcher bar for guardians, and synchronized Day/Night/System display themes.</p>
        <?php endif; ?>
      </div>

      <div class="surface-card">
        <span class="eyebrow">COMPATIBILITY &amp; UPDATES</span>
        <h2 style="font-size:1.65rem;margin-top:14px;">Installation &amp; safe update notes</h2>
        <div class="why-list">
          <article>
            <span>01</span>
            <div>
              <h3>Connect to your school domain</h3>
              <p>Open the installed app and enter your school's web address (for example, your school subdomain) to sign in.</p>
            </div>
          </article>
          <article>
            <span>02</span>
            <div>
              <h3>Automatic version check</h3>
              <p>Older client builds below the minimum supported version prompt users to install the latest release before syncing.</p>
            </div>
          </article>
          <article>
            <span>03</span>
            <div>
              <h3>Clean upgrade on Android &amp; Windows</h3>
              <p>Download the matching package above and install over your existing build. Your school records remain safely stored on your school server.</p>
            </div>
          </article>
        </div>
      </div>
    </div>
  </section>
</main>
<?php landing_footer(); ?>
