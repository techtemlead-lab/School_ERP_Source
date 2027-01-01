"""Regression probes authored by Gate 2 Challenger for reproducible public-landing bugs."""
from __future__ import annotations

import http.client
import re
import sys
from playwright.sync_api import sync_playwright

PRIMARY_HOST = 'schoolmng.localhost:8087'
DEMO_HOST = 'demo.schoolmng.localhost:8088'
PRIMARY_BASE = 'http://schoolmng.localhost:8087'


def raw_get(port: int, host: str, path: str) -> tuple[int, str]:
    conn = http.client.HTTPConnection('127.0.0.1', port, timeout=15)
    conn.request('GET', path, headers={'Host': host, 'Connection': 'close'})
    resp = conn.getresponse()
    body = resp.read().decode('utf-8', errors='replace')
    conn.close()
    return resp.status, body


def check_http_regressions() -> list[str]:
    failures: list[str] = []

    # 1. /demo/?lang=bn must translate <meta name="description">
    status, body = raw_get(8087, PRIMARY_HOST, '/demo/?lang=bn')
    if status != 200:
        failures.append(f'/demo/?lang=bn returned {status}')
    else:
        m = re.search(r'<meta\s+name="description"\s+content="([^"]*)"', body)
        desc = m.group(1) if m else ''
        if 'Visit the fictional Bangladesh school website' in desc or not re.search(r'[\u0980-\u09FF]', desc):
            failures.append(f'/demo/?lang=bn meta description untranslated: {desc!r}')

    # 2. Dot-segment traversal /landing/../features on demo host must return 404 (not 200)
    d_status, _ = raw_get(8088, DEMO_HOST, '/landing/../features')
    if d_status != 404:
        failures.append(f'Demo host /landing/../features returned {d_status} instead of 404')

    return failures


def check_browser_regressions() -> list[str]:
    failures: list[str] = []
    with sync_playwright() as p:
        browser = p.chromium.launch(channel='msedge', headless=True)

        # 3. 320px narrow mobile header must not clip #open-appearance or #mobile-nav-toggle
        ctx320 = browser.new_context(viewport={'width': 320, 'height': 568})
        p320 = ctx320.new_page()
        p320.goto(PRIMARY_BASE + '/?lang=en', wait_until='networkidle')
        hdr = p320.evaluate("""() => {
            const tools = document.querySelector('.header-tools').getBoundingClientRect();
            const mob = document.getElementById('mobile-nav-toggle').getBoundingClientRect();
            const hit = document.elementFromPoint(mob.left + mob.width / 2, mob.top + mob.height / 2);
            return {
                vw: window.innerWidth,
                toolsRight: Math.round(tools.right),
                mobLeft: Math.round(mob.left),
                mobRight: Math.round(mob.right),
                mobHit: hit ? hit.tagName : null,
            };
        }""")
        if hdr['toolsRight'] > hdr['vw'] or hdr['mobRight'] > hdr['vw'] or hdr['mobHit'] is None:
            failures.append(f'320px header controls clipped off-screen: {hdr}')
        ctx320.close()

        # 4. Keyboard Tab onto below-the-fold [data-tooltip] controls must keep tooltip visible
        ctx = browser.new_context(viewport={'width': 1280, 'height': 800})
        page = ctx.new_page()
        page.goto(PRIMARY_BASE + '/?lang=en', wait_until='networkidle')
        page.evaluate('window.scrollTo(0, 0)')
        below_fold_hidden = []
        for _ in range(25):
            page.keyboard.press('Tab')
            page.wait_for_timeout(80)
            st = page.evaluate("""() => {
                const el = document.activeElement;
                const tip = document.getElementById('erp-tooltip');
                return {
                    text: (el?.textContent || '').trim(),
                    hasTip: el?.hasAttribute('data-tooltip') || false,
                    tipHidden: tip ? tip.hidden : true,
                    tipVisible: tip ? tip.dataset.visible : 'false',
                };
            }""")
            if st['hasTip'] and st['text'] in ('Monthly', 'Quarterly', 'Yearly', '?'):
                if st['tipHidden'] or st['tipVisible'] != 'true':
                    below_fold_hidden.append(st['text'])
        if below_fold_hidden:
            failures.append(f'Below-fold [data-tooltip] hidden after Tab scroll: {below_fold_hidden}')

        # 5. All [data-tooltip] elements across /, /download, /demo/ must be keyboard-focusable
        for route in ('/', '/download', '/demo/'):
            page.goto(PRIMARY_BASE + route, wait_until='networkidle')
            unfocusable = page.evaluate("""() => {
                return Array.from(document.querySelectorAll('[data-tooltip]'))
                    .filter((el) => {
                        if (el.tabIndex >= 0) return false;
                        // label wrapping a focusable control is reachable via its control
                        if (el.tagName === 'LABEL' && el.querySelector('input, select, textarea, button')) return false;
                        return true;
                    })
                    .map((el) => el.tagName + '.' + (el.className || ''));
            }""")
            if unfocusable:
                failures.append(f'Non-focusable [data-tooltip] elements on {route}: {unfocusable}')

        # 6. Escape inside #appearance-dialog when tooltip is open should dismiss tooltip first
        page.goto(PRIMARY_BASE + '/?lang=en', wait_until='networkidle')
        page.locator('#open-appearance').click()
        page.locator('#background-theme').focus()
        page.wait_for_timeout(50)
        page.keyboard.press('Escape')
        page.wait_for_timeout(50)
        esc_state = page.evaluate("""() => {
            const d = document.getElementById('appearance-dialog');
            const tip = document.getElementById('erp-tooltip');
            return { dialogOpen: d.open, tipHidden: tip ? tip.hidden : true };
        }""")
        if not esc_state['dialogOpen'] or not esc_state['tipHidden']:
            failures.append(f'Escape with tooltip open inside dialog failed: {esc_state}')

        ctx.close()
        browser.close()
    return failures


def main() -> int:
    failures = check_http_regressions() + check_browser_regressions()
    if failures:
        for item in failures:
            print('FAIL:', item)
        return 1
    print('PASS all Gate 2 challenger landing regressions')
    return 0


if __name__ == '__main__':
    sys.exit(main())
