<?php
/**
 * config/agency_credit.php
 * -----------------------------------------------------------
 * Reusable interactive footer credit badge ("Developed by [TechTeam]")
 * with an auto-show / auto-hide floating hover tooltip/popover card for all
 * public school websites (safe in both main and ERP_ROLE=tenant runtimes).
 */

require_once __DIR__ . '/runtime.php';
require_once __DIR__ . '/branding_policy.php';

if (!function_exists('erp_render_agency_footer_credit')) {
    function erp_render_agency_footer_credit(string $variant = 'dark', string $asset_prefix = ''): string
    {
        if (!erp_branding_resolve_show('public_website_footer', true)) {
            return '';
        }

        static $assets_emitted = false;

        $agency_name  = trim((string) erp_env('ERP_AGENCY_NAME', 'TechTeamLead')) ?: 'TechTeamLead';
        $agency_sub   = trim((string) erp_env('ERP_AGENCY_TAGLINE', 'Enterprise EdTech, Cloud ERP & Custom Software Agency'));
        $agency_url   = trim((string) erp_env('ERP_AGENCY_URL', 'https://techteamlead.com')) ?: 'https://techteamlead.com';
        $erp_url      = rtrim(erp_primary_url(), '/');
        $demo_url     = $erp_url . '/demo/#request';
        $agency_email = trim((string) erp_env('ERP_AGENCY_EMAIL', 'techtemlead@gmail.com'));
        $agency_phone = trim((string) erp_env('ERP_AGENCY_PHONE', ''));

        $agency_host  = (string) (parse_url($agency_url, PHP_URL_HOST) ?: 'techteamlead.com');
        $erp_host     = (string) (parse_url($erp_url, PHP_URL_HOST) ?: erp_primary_host());
        $asset_base   = rtrim($asset_prefix, '/') !== ''
            ? rtrim($asset_prefix, '/') . '/assets/'
            : 'assets/';
        $wordmark_url = ($variant === 'light')
            ? $asset_base . 'techteam-logo.svg'
            : $asset_base . 'techteam-logo-white.svg';
        $horizontal_logo_url = $asset_base . 'techteam-logo-horizontal.svg';

        $theme_cls = ($variant === 'light') ? 'ttl-credit-light' : 'ttl-credit-dark';
        $uid = 'ttlCredit_' . substr(md5($variant . '|' . mt_rand()), 0, 8);

        $esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        ob_start();
        if (!$assets_emitted):
            $assets_emitted = true;
        ?>
<style>
.ttl-credit-wrap {
    position: relative;
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    font-family: inherit;
    z-index: 40;
}
.ttl-credit-top-row {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.ttl-credit-under-url {
    display: block;
    font-size: 10.5px;
    font-weight: 600;
    line-height: 1.15;
    text-decoration: none !important;
    letter-spacing: 0.15px;
}
.ttl-credit-dark .ttl-credit-under-url { color: #94a3b8 !important; }
.ttl-credit-dark .ttl-credit-under-url:hover { color: #5eead4 !important; }
.ttl-credit-light .ttl-credit-under-url { color: #16285B !important; }
.ttl-credit-light .ttl-credit-under-url:hover { color: #0f766e !important; }
.ttl-credit-prefix {
    font-size: 12px;
    opacity: 0.85;
}
.ttl-credit-trigger {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 5px 11px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    text-decoration: none !important;
    cursor: pointer;
    transition: transform .18s ease, box-shadow .18s ease, background-color .18s ease, border-color .18s ease;
}
.ttl-credit-wordmark {
    height: 13px;
    width: auto;
    display: block;
    flex-shrink: 0;
}
.ttl-credit-dark .ttl-credit-prefix { color: #94a3b8; }
.ttl-credit-dark .ttl-credit-trigger {
    color: #cbd5e1 !important;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.2);
}
.ttl-credit-dark .ttl-credit-trigger:hover,
.ttl-credit-dark.ttl-credit-wrap:hover .ttl-credit-trigger,
.ttl-credit-dark.ttl-credit-wrap.ttl-open .ttl-credit-trigger {
    background: rgba(29, 181, 172, 0.2);
    border-color: #1db5ac;
    color: #ffffff !important;
    box-shadow: 0 4px 14px rgba(29, 181, 172, 0.28);
}
.ttl-credit-light .ttl-credit-prefix { color: #475569; }
.ttl-credit-light .ttl-credit-trigger {
    color: #475569 !important;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.06);
}
.ttl-credit-light .ttl-credit-trigger:hover,
.ttl-credit-light.ttl-credit-wrap:hover .ttl-credit-trigger,
.ttl-credit-light.ttl-credit-wrap.ttl-open .ttl-credit-trigger {
    background: #f0fdfa;
    border-color: #0f766e;
    color: #0f766e !important;
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.16);
}
.ttl-credit-popover {
    position: absolute;
    bottom: calc(100% + 12px);
    left: 50%;
    transform: translate(-50%, 8px) scale(0.97);
    width: 320px;
    max-width: calc(100vw - 24px);
    background: #ffffff;
    color: #0f172a;
    border: 1px solid #cbd5e1;
    border-radius: 14px;
    padding: 14px 15px;
    box-shadow: 0 20px 44px rgba(15, 23, 42, 0.24), 0 4px 12px rgba(15, 23, 42, 0.08);
    text-align: left;
    z-index: 9999;
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity .18s ease, transform .18s ease, visibility .18s ease;
}
.ttl-credit-popover::after {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: -14px;
    height: 14px;
}
.ttl-credit-wrap.ttl-open .ttl-credit-popover,
.ttl-credit-wrap:hover .ttl-credit-popover,
.ttl-credit-wrap:focus-within .ttl-credit-popover {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
    transform: translate(-50%, 0) scale(1);
}
.ttl-pop-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding-bottom: 9px;
    margin-bottom: 9px;
    border-bottom: 1px solid #e2e8f0;
}
.ttl-pop-logo-pill {
    display: inline-flex;
    align-items: center;
    padding: 4px 8px;
    border-radius: 7px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
.ttl-pop-logo-pill img {
    height: 19px;
    width: auto;
    display: block;
}
.ttl-pop-verified {
    font-size: 10px;
    font-weight: 700;
    color: #0f766e;
    background: #f0fdfa;
    border: 1px solid #99f6e4;
    border-radius: 999px;
    padding: 2px 8px;
    white-space: nowrap;
}
.ttl-pop-title {
    font-size: 13.5px;
    font-weight: 800;
    color: #16285B;
    margin: 0 0 2px;
    line-height: 1.3;
}
.ttl-pop-desc {
    font-size: 11.8px;
    line-height: 1.5;
    color: #475569;
    margin: 0 0 10px;
}
.ttl-pop-list {
    display: grid;
    gap: 5px;
    margin: 0 0 11px;
    padding: 0;
    list-style: none;
    font-size: 11.8px;
}
.ttl-pop-list li {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #334155;
    line-height: 1.35;
    word-break: break-word;
}
.ttl-pop-list svg {
    width: 13px;
    height: 13px;
    color: #0f766e;
    flex-shrink: 0;
}
.ttl-pop-list a {
    color: #1e3a8a !important;
    font-weight: 600;
    text-decoration: none;
}
.ttl-pop-list a:hover {
    text-decoration: underline !important;
}
.ttl-pop-cta {
    display: block;
    width: 100%;
    text-align: center;
    padding: 7px 12px;
    border-radius: 8px;
    background: linear-gradient(135deg, #16285B 0%, #0f766e 100%);
    color: #ffffff !important;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none !important;
    box-sizing: border-box;
}
.ttl-pop-cta:hover {
    filter: brightness(1.06);
}
@media (prefers-reduced-motion: reduce) {
    .ttl-credit-trigger,
    .ttl-credit-popover {
        transition: none !important;
    }
}
@media print {
    .ttl-credit-wrap,
    .ttl-credit-popover {
        display: none !important;
    }
    .ttl-print-footer {
        display: block !important;
        position: fixed !important;
        bottom: 0 !important;
        left: 0 !important;
        right: 0 !important;
        background: #ffffff !important;
        border-top: 1px solid #cbd5e1 !important;
        padding: 3px 8px 0 !important;
        text-align: right !important;
        z-index: 9999 !important;
    }
}
.ttl-print-footer {
    display: none;
}
</style>
<script>
(function () {
    if (window.__ttlCreditInit) return;
    window.__ttlCreditInit = true;
    function clampPopover(wrap) {
        var pop = wrap.querySelector('.ttl-credit-popover');
        if (!pop) return;
        pop.style.left = '50%';
        pop.style.right = 'auto';
        var rect = pop.getBoundingClientRect();
        var vw = window.innerWidth || document.documentElement.clientWidth || 1024;
        if (rect.right > vw - 12) {
            var shiftR = rect.right - (vw - 12);
            pop.style.left = 'calc(50% - ' + Math.round(shiftR) + 'px)';
        } else if (rect.left < 12) {
            var shiftL = 12 - rect.left;
            pop.style.left = 'calc(50% + ' + Math.round(shiftL) + 'px)';
        }
    }
    function bindAll() {
        document.querySelectorAll('.ttl-credit-wrap').forEach(function (wrap) {
            if (wrap.dataset.ttlBound) return;
            wrap.dataset.ttlBound = '1';
            var hideTimer = null;
            function openIt() {
                if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
                wrap.classList.add('ttl-open');
                clampPopover(wrap);
            }
            function closeSoon() {
                if (hideTimer) clearTimeout(hideTimer);
                hideTimer = setTimeout(function () { wrap.classList.remove('ttl-open'); }, 160);
            }
            wrap.addEventListener('mouseenter', openIt);
            wrap.addEventListener('mouseleave', closeSoon);
            wrap.addEventListener('focusin', openIt);
            wrap.addEventListener('focusout', closeSoon);
            if (wrap.classList.contains('ttl-open')) {
                clampPopover(wrap);
            }
            var trig = wrap.querySelector('.ttl-credit-trigger');
            if (trig && window.matchMedia && window.matchMedia('(hover: none)').matches) {
                trig.addEventListener('click', function (ev) {
                    if (!wrap.classList.contains('ttl-open')) {
                        ev.preventDefault();
                        openIt();
                    }
                });
            }
        });
    }
    document.addEventListener('click', function (ev) {
        document.querySelectorAll('.ttl-credit-wrap.ttl-open').forEach(function (w) {
            if (!w.contains(ev.target)) w.classList.remove('ttl-open');
        });
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            document.querySelectorAll('.ttl-credit-wrap.ttl-open').forEach(function (w) {
                w.classList.remove('ttl-open');
            });
        }
    });
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', bindAll); }
    else { bindAll(); }
})();
</script>
        <?php
        endif;
        ?>
<span class="ttl-credit-wrap <?php echo $esc($theme_cls); ?>" id="<?php echo $esc($uid); ?>">
    <span class="ttl-credit-top-row">
        <span class="ttl-credit-prefix">Developed by</span>
        <a href="<?php echo $esc($agency_url); ?>" target="_blank" rel="noopener noreferrer" class="ttl-credit-trigger" aria-label="<?php echo $esc($agency_name); ?>" aria-describedby="<?php echo $esc($uid . '_pop'); ?>">
            <img src="<?php echo $esc($wordmark_url); ?>" alt="TechTeam" class="ttl-credit-wordmark">
            <svg viewBox="0 0 16 16" width="12" height="12" fill="currentColor" style="opacity:0.8;flex-shrink:0;" aria-hidden="true"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/><path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0"/></svg>
        </a>
    </span>
    <a href="<?php echo $esc($agency_url); ?>" target="_blank" rel="noopener noreferrer" class="ttl-credit-under-url"><?php echo $esc($agency_host); ?></a>
    <div class="ttl-credit-popover" id="<?php echo $esc($uid . '_pop'); ?>" role="tooltip">
        <div class="ttl-pop-head">
            <span class="ttl-pop-logo-pill">
                <img src="<?php echo $esc($horizontal_logo_url); ?>" alt="<?php echo $esc($agency_name); ?>">
            </span>
            <span class="ttl-pop-verified">&#10003; Official Developer</span>
        </div>
        <div class="ttl-pop-title"><?php echo $esc($agency_name); ?> &mdash; <?php echo $esc($agency_sub); ?></div>
        <p class="ttl-pop-desc">Complete Cloud School, College &amp; Madrasah ERP, Smart Institutional Websites, Biometric/RFID &amp; Payment Automation.</p>
        <ul class="ttl-pop-list">
            <li>
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M0 8a8 8 0 1 1 16 0A8 8 0 0 1 0 8m7.5-6.923c-.67.204-1.335.82-1.887 1.855A8 8 0 0 0 5.145 4H7.5zM4.09 4a9.3 9.3 0 0 1 .64-1.539 7 7 0 0 1 .597-.933A7.03 7.03 0 0 0 2.255 4zm-.582 3.5c.03-.877.138-1.718.312-2.5H1.674a7 7 0 0 0-.656 2.5zM4.847 5a12.5 12.5 0 0 0-.338 2.5H7.5V5zM8.5 5v2.5h2.99a12.5 12.5 0 0 0-.337-2.5zM4.51 8.5a12.5 12.5 0 0 0 .337 2.5H7.5V8.5zm3.99 0V11h2.653c.187-.765.306-1.608.338-2.5zM5.145 12q.208.58.468 1.068c.552 1.035 1.218 1.65 1.887 1.855V12zm.182 2.472a7 7 0 0 1-.597-.933A9.3 9.3 0 0 1 4.09 12H2.255a7 7 0 0 0 3.072 2.472M3.82 11a13.7 13.7 0 0 1-.312-2.5h-2.49c.062.89.291 1.733.656 2.5zm6.853 3.472A7 7 0 0 0 13.745 12H11.91a9.3 9.3 0 0 1-.64 1.539 7 7 0 0 1-.597.933M8.5 12v2.923c.67-.204 1.335-.82 1.887-1.855q.26-.487.468-1.068zm3.68-1h2.146c.365-.767.594-1.61.656-2.5h-2.49a13.7 13.7 0 0 1-.312 2.5m2.802-3.5a7 7 0 0 0-.656-2.5H12.18c.174.782.282 1.623.312 2.5zM11.27 2.461c.247.464.462.98.64 1.539h1.835a7 7 0 0 0-3.072-2.472c.218.284.418.598.597.933M10.855 4a8 8 0 0 0-.468-1.068C9.835 1.897 9.17 1.282 8.5 1.077V4z"/></svg>
                <span>Website: <a href="<?php echo $esc($agency_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo $esc($agency_host); ?></a></span>
            </li>
            <li>
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8.211 2.047a.5.5 0 0 0-.422 0l-7.5 3.5a.5.5 0 0 0 .025.917l7.5 3a.5.5 0 0 0 .372 0L14 7.14V13a1 1 0 0 0-1 1v2h3v-2a1 1 0 0 0-1-1V6.739l.686-.275a.5.5 0 0 0 .025-.917z"/><path d="M4.176 9.032a.5.5 0 0 0-.656.327l-.5 1.7a.5.5 0 0 0 .294.605l4.5 1.8a.5.5 0 0 0 .372 0l4.5-1.8a.5.5 0 0 0 .294-.605l-.5-1.7a.5.5 0 0 0-.656-.327L8 10.466z"/></svg>
                <span>School ERP: <a href="<?php echo $esc($erp_url . '/'); ?>" target="_blank" rel="noopener noreferrer"><?php echo $esc($erp_host); ?></a></span>
            </li>
            <?php if ($agency_email !== ''): ?>
            <li>
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v.217l7 4.2 7-4.2V4a1 1 0 0 0-1-1zm13 2.383-4.708 2.825L15 11.105zm-.034 6.876-5.64-3.471L8 9.583l-1.326-.795-5.64 3.47A1 1 0 0 0 2 13h12a1 1 0 0 0 .966-.741M1 11.105l4.708-2.897L1 5.383z"/></svg>
                <span>Email: <a href="mailto:<?php echo $esc($agency_email); ?>"><?php echo $esc($agency_email); ?></a></span>
            </li>
            <?php endif; ?>
            <?php if ($agency_phone !== ''): ?>
            <li>
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M1.885.511a1.745 1.745 0 0 1 2.61.163L6.29 2.98c.329.423.445.974.315 1.494l-.547 2.19a.68.68 0 0 0 .178.643l2.457 2.457a.68.68 0 0 0 .644.178l2.189-.547a1.75 1.75 0 0 1 1.494.315l2.306 1.794c.829.645.905 1.87.163 2.611l-1.034 1.034c-.74.74-1.846 1.065-2.877.702a18.6 18.6 0 0 1-7.01-4.42 18.6 18.6 0 0 1-4.42-7.009c-.362-1.03-.037-2.137.703-2.877z"/></svg>
                <span>Phone: <a href="tel:<?php echo $esc($agency_phone); ?>"><?php echo $esc($agency_phone); ?></a></span>
            </li>
            <?php endif; ?>
        </ul>
        <a href="<?php echo $esc($demo_url); ?>" target="_blank" rel="noopener noreferrer" class="ttl-pop-cta">Get School ERP / Contact Us &rarr;</a>
    </div>
</span>
<?php echo erp_render_powered_by_block(['surface' => 'public_website_footer', 'logo_prefix' => $asset_prefix, 'size' => 'full', 'class' => 'ttl-print-footer', 'include_css' => true]); ?>
        <?php
        return trim((string) ob_get_clean());
    }
}
