"""Black-box headless Edge browser verification for School ERP multi-page public site."""
from __future__ import annotations

import sys
from playwright.sync_api import sync_playwright

BASE_URL = 'http://schoolmng.localhost:8087'
ROUTES = [
    '/',
    '/features',
    '/plans',
    '/why-us',
    '/download',
    '/contact',
    '/demo/',
    '/privacy.php',
    '/policy.php',
    '/terms.php',
]
MONO_ROUTES = {'/', '/features', '/plans', '/why-us', '/download', '/contact', '/demo/'}
VIEWPORTS = [(1440, 900), (1280, 800), (390, 844)]


def assert_tooltip_visible_and_in_viewport(page, expected_in_dialog: bool = False) -> None:
    tip = page.locator('#erp-tooltip[role="tooltip"]')
    tip.wait_for(state='visible', timeout=3000)
    info = page.evaluate(
        """() => {
            const el = document.getElementById('erp-tooltip');
            if (!el) return null;
            const r = el.getBoundingClientRect();
            const cx = r.left + r.width / 2;
            const cy = r.top + r.height / 2;
            const prevPe = el.style.pointerEvents;
            el.style.pointerEvents = 'auto';
            let topEl = null;
            try {
                topEl = document.elementFromPoint(cx, cy);
            } finally {
                el.style.pointerEvents = prevPe;
            }
            const cs = getComputedStyle(el);
            return {
                hidden: el.hidden,
                text: (el.textContent || '').trim(),
                opacity: cs.opacity,
                visibility: cs.visibility,
                left: r.left,
                right: r.right,
                top: r.top,
                bottom: r.bottom,
                width: r.width,
                height: r.height,
                vw: window.innerWidth,
                vh: window.innerHeight,
                inDialog: el.closest('dialog[open]') !== null,
                hitByPointer: topEl === el || el.contains(topEl),
            };
        }"""
    )
    assert info is not None and not info['hidden'], f'Tooltip not visible: {info}'
    assert info['text'], f'Tooltip text empty: {info}'
    assert info['width'] > 0 and info['height'] > 0, f'Tooltip zero box: {info}'
    assert info['left'] >= 0 and info['right'] <= info['vw'], f'Tooltip X overflow: {info}'
    assert info['top'] >= 0 and info['bottom'] <= info['vh'], f'Tooltip Y overflow: {info}'
    if expected_in_dialog:
        assert info['inDialog'], f'Dialog tooltip not mounted inside dialog[open]: {info}'
        assert info['hitByPointer'], f'Dialog tooltip occluded at center: {info}'


def dismiss_tooltip_with_escape(page) -> None:
    page.keyboard.press('Escape')
    hidden = page.evaluate(
        """() => {
            const el = document.getElementById('erp-tooltip');
            return !el || el.hidden === true;
        }"""
    )
    assert hidden, 'Tooltip was not dismissed by Escape'


def verify_fonts(page, route: str, lang: str) -> None:
    font_data = page.evaluate(
        """async () => {
            await document.fonts.ready;
            const loaded = Array.from(document.fonts)
                .filter((f) => f.status === 'loaded')
                .map((f) => f.family.replace(/['"]/g, ''));
            const bodyFont = getComputedStyle(document.body).fontFamily;
            const h1 = document.querySelector('h1');
            const h1Font = h1 ? getComputedStyle(h1).fontFamily : '';
            const monoEl = document.querySelector('.mono, .feature-number, .price, .dl-meta, .kpi-value');
            const monoFont = monoEl ? getComputedStyle(monoEl).fontFamily : '';
            return {
                loaded: Array.from(new Set(loaded)),
                bodyFont,
                h1Font,
                monoFont,
            };
        }"""
    )
    loaded = set(font_data['loaded'])
    if lang == 'en':
        assert 'Plus Jakarta Sans' in loaded, (route, lang, font_data)
        assert 'Inter' in loaded, (route, lang, font_data)
        assert 'Plus Jakarta Sans' in font_data['h1Font'], (route, lang, font_data)
        assert 'Inter' in font_data['bodyFont'], (route, lang, font_data)
    else:
        assert 'Hind Siliguri' in loaded, (route, lang, font_data)
        assert 'Hind Siliguri' in font_data['bodyFont'], (route, lang, font_data)
        assert 'Hind Siliguri' in font_data['h1Font'], (route, lang, font_data)

    if route in MONO_ROUTES:
        assert 'JetBrains Mono' in loaded, (route, lang, font_data)
        assert 'JetBrains Mono' in font_data['monoFont'], (route, lang, font_data)


def verify_all_routes(browser) -> None:
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    page = context.new_page()
    page_errors: list[str] = []
    console_errors: list[str] = []
    page.on('pageerror', lambda err: page_errors.append(f'{page.url}: {err}'))
    page.on('console', lambda msg: console_errors.append(f'{page.url}: {msg.text}') if msg.type == 'error' else None)

    for lang in ('en', 'bn'):
        for route in ROUTES:
            sep = '&' if '?' in route else '?'
            url = f'{BASE_URL}{route}{sep}lang={lang}'
            resp = page.goto(url, wait_until='load', timeout=30000)
            assert resp is not None and resp.status == 200, (url, resp.status if resp else None)

            html_lang = page.get_attribute('html', 'lang')
            assert html_lang == lang, (url, html_lang)

            verify_fonts(page, route, lang)

            for vw, vh in VIEWPORTS:
                page.set_viewport_size({'width': vw, 'height': vh})
                overflow = page.evaluate(
                    '() => ({sw: document.documentElement.scrollWidth, iw: window.innerWidth})'
                )
                assert overflow['sw'] <= overflow['iw'], (url, vw, vh, overflow)

            page.set_viewport_size({'width': 1440, 'height': 900})

            # Hover + keyboard focus tooltip check on #open-appearance
            trigger = page.locator('#open-appearance')
            trigger.hover()
            assert_tooltip_visible_and_in_viewport(page)
            dismiss_tooltip_with_escape(page)

            trigger.focus()
            assert_tooltip_visible_and_in_viewport(page)
            dismiss_tooltip_with_escape(page)

    assert not page_errors, f'Uncaught page errors: {page_errors}'
    assert not console_errors, f'Console errors: {console_errors}'
    context.close()
    print(f'PASS all {len(ROUTES)} routes x 2 langs across 3 viewports (0 errors, 0 overflow, loaded fonts & tooltips)')


def verify_interactive_controls(browser) -> None:
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    page = context.new_page()
    page_errors: list[str] = []
    console_errors: list[str] = []
    page.on('pageerror', lambda err: page_errors.append(f'{page.url}: {err}'))
    page.on('console', lambda msg: console_errors.append(f'{page.url}: {msg.text}') if msg.type == 'error' else None)

    # 1. Home page: role tabs + appearance dialog + dialog tooltip + theme/mode/background switching
    page.goto(f'{BASE_URL}/?lang=en', wait_until='load', timeout=30000)
    page.evaluate('() => document.fonts.ready')

    # Role preview tabs on /
    for tab_id, panel_id in [
        ('tab-home-teacher', 'panel-home-teacher'),
        ('tab-home-student', 'panel-home-student'),
        ('tab-home-admin', 'panel-home-admin'),
    ]:
        page.locator(f'#{tab_id}').click()
        assert page.get_attribute(f'#{tab_id}', 'aria-selected') == 'true', tab_id
        assert page.locator(f'#{panel_id}').is_visible(), panel_id

    # Open appearance dialog and verify label.background-label tooltip inside top-layer dialog
    page.locator('#open-appearance').click()
    assert page.locator('#appearance-dialog[open]').is_visible()

    bg_label_title = page.locator('label.background-label strong')
    bg_label_title.hover()
    assert_tooltip_visible_and_in_viewport(page, expected_in_dialog=True)

    # Also test focusin inside dialog via #background-theme select
    page.locator('#background-theme').focus()
    assert_tooltip_visible_and_in_viewport(page, expected_in_dialog=True)
    dismiss_tooltip_with_escape(page)

    # Re-open dialog if Escape closed the native modal dialog
    if not page.locator('#appearance-dialog[open]').is_visible():
        page.locator('#open-appearance').click()
        assert page.locator('#appearance-dialog[open]').is_visible()

    before_tokens = page.evaluate(
        """() => {
            const cs = getComputedStyle(document.documentElement);
            const bf = getComputedStyle(document.body, '::before');
            return {
                theme: document.documentElement.dataset.colourTheme,
                appearance: document.documentElement.dataset.appearance,
                background: document.documentElement.dataset.background,
                green: cs.getPropertyValue('--green').trim(),
                paper: cs.getPropertyValue('--paper').trim(),
                beforeDisplay: bf.display,
                beforeBg: bf.backgroundImage,
            };
        }"""
    )

    # Switch colour theme -> cobalt, mode -> night, background -> aurora
    page.locator('[data-colour-theme="cobalt"]').click()
    page.locator('input[name="appearance_mode"][value="night"]').check(force=True)
    page.locator('#background-theme').select_option('aurora')

    after_aurora = page.evaluate(
        """() => {
            const cs = getComputedStyle(document.documentElement);
            const bf = getComputedStyle(document.body, '::before');
            return {
                theme: document.documentElement.dataset.colourTheme,
                appearance: document.documentElement.dataset.appearance,
                background: document.documentElement.dataset.background,
                green: cs.getPropertyValue('--green').trim(),
                paper: cs.getPropertyValue('--paper').trim(),
                beforeDisplay: bf.display,
                beforeBg: bf.backgroundImage,
                beforeAnim: bf.animationName,
            };
        }"""
    )
    assert after_aurora['theme'] == 'cobalt', after_aurora
    assert after_aurora['appearance'] == 'night', after_aurora
    assert after_aurora['background'] == 'aurora', after_aurora
    assert after_aurora['green'] != before_tokens['green'], (before_tokens, after_aurora)
    assert after_aurora['paper'] != before_tokens['paper'], (before_tokens, after_aurora)
    assert after_aurora['beforeDisplay'] != 'none' and 'gradient' in after_aurora['beforeBg'], after_aurora
    assert after_aurora['beforeAnim'] and after_aurora['beforeAnim'] != 'none', after_aurora

    # Switch colour theme -> coral, background -> grid
    page.locator('[data-colour-theme="coral"]').click()
    page.locator('#background-theme').select_option('grid')
    after_grid = page.evaluate(
        """() => {
            const cs = getComputedStyle(document.documentElement);
            const bf = getComputedStyle(document.body, '::before');
            return {
                theme: document.documentElement.dataset.colourTheme,
                background: document.documentElement.dataset.background,
                green: cs.getPropertyValue('--green').trim(),
                beforeBg: bf.backgroundImage,
            };
        }"""
    )
    assert after_grid['theme'] == 'coral', after_grid
    assert after_grid['background'] == 'grid', after_grid
    assert after_grid['green'] != after_aurora['green'], (after_aurora, after_grid)
    assert after_grid['beforeBg'] != after_aurora['beforeBg'], (after_aurora, after_grid)

    page.locator('#done-appearance').click()
    assert not page.locator('#appearance-dialog[open]').is_visible()

    # 2. Features page category filter tabs
    page.goto(f'{BASE_URL}/features?lang=en', wait_until='load', timeout=30000)
    for tab_id, panel_id in [
        ('tab-feat-academics', 'panel-feat-academics'),
        ('tab-feat-finance', 'panel-feat-finance'),
        ('tab-feat-operations', 'panel-feat-operations'),
        ('tab-feat-all', 'panel-feat-all'),
    ]:
        page.locator(f'#{tab_id}').click()
        assert page.get_attribute(f'#{tab_id}', 'aria-selected') == 'true', tab_id
        assert page.locator(f'#{panel_id}').is_visible(), panel_id

    # 3. Mobile navigation drawer on 390x844 (open + Escape close)
    page.set_viewport_size({'width': 390, 'height': 844})
    toggle = page.locator('#mobile-nav-toggle')
    nav_panel = page.locator('#site-nav-panel')
    assert toggle.is_visible()
    assert toggle.get_attribute('aria-expanded') == 'false'
    toggle.click()
    assert toggle.get_attribute('aria-expanded') == 'true'
    assert nav_panel.get_attribute('data-open') == 'true'
    assert page.locator('#site-nav-panel a[href="/plans"]').is_visible()
    page.keyboard.press('Escape')
    assert toggle.get_attribute('aria-expanded') == 'false'
    assert nav_panel.get_attribute('data-open') == 'false'

    # 4. Plans billing tooltip check + Download release pill tooltip check
    page.set_viewport_size({'width': 1440, 'height': 900})
    page.goto(f'{BASE_URL}/plans?lang=en', wait_until='load', timeout=30000)
    page.locator('.info-tip').first.focus()
    assert_tooltip_visible_and_in_viewport(page)
    dismiss_tooltip_with_escape(page)

    page.goto(f'{BASE_URL}/download?lang=en', wait_until='load', timeout=30000)
    page.locator('.dl-version-pill').hover()
    assert_tooltip_visible_and_in_viewport(page)
    dismiss_tooltip_with_escape(page)

    assert not page_errors, f'Uncaught page errors: {page_errors}'
    assert not console_errors, f'Console errors: {console_errors}'
    context.close()
    print('PASS interactive tabs, dialog top-layer tooltip, theme/mode/background switching, and mobile nav drawer')


def main() -> int:
    with sync_playwright() as p:
        browser = p.chromium.launch(
            channel='msedge',
            headless=True,
            args=['--host-resolver-rules=MAP schoolmng.localhost 127.0.0.1'],
        )
        try:
            verify_all_routes(browser)
            verify_interactive_controls(browser)
        finally:
            browser.close()
    return 0


if __name__ == '__main__':
    sys.exit(main())
