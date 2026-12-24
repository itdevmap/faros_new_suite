"""Real loopback HTTP and native browser timing. No mocked responses/timers.
Creates only its own standard local Laravel session for an already authorized
actor. Captures secret stdout in memory; never writes cookies or financial PII.
"""
from pathlib import Path
import datetime, json, os, re, subprocess, sys, time, urllib.parse
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-23/detail-fast-01'
label = sys.argv[1] if len(sys.argv) == 2 else 'actual'
assert re.fullmatch(r'[a-z0-9-]+', label) and not (OUT / ('browser-' + label + '.json')).exists()
target_file = OUT / 'actual.json'
if not target_file.exists():
    target_file = ROOT / 'docs/evidence/closing/2026-12-22/detail-01/actual.json'
actual = json.loads(target_file.read_text())
tasks = actual['tasks']
samples = sorted([t for t in tasks if t['kind'] == 'detail' and 'variant' not in t], key=lambda t: (t['source_id'] != 3, t['source_id']))
cookie = json.loads(subprocess.check_output(['php', str(ROOT / 'scripts/closing-detail-fast-session.php'), '4'], cwd=ROOT))
checks, timings, errors = [], [], []

def check(name, passed):
    checks.append({'name': name, 'passed': bool(passed)})
    if not passed:
        raise RuntimeError(name)

def timed(page, company, name, path, action):
    started_at = datetime.datetime.now(datetime.timezone.utc).isoformat()
    started = time.perf_counter()
    with page.expect_response(lambda r: urllib.parse.urlsplit(r.url).path == path, timeout=30000) as response:
        action()
    r = response.value
    body = r.json()
    selector = '[data-closing-journal]' if path.endswith('/journal') else '[data-closing-detail]'
    page.wait_for_function("s => {const p=document.querySelector(s);return p&&!p.hidden&&!p.hasAttribute('aria-busy')&&p.querySelector('tbody');}", arg=selector, timeout=30000)
    elapsed = round(time.perf_counter() - started, 3)
    timings.append({'company': company, 'action': name, 'started_at': started_at, 'elapsed_to_render_seconds': elapsed, 'http_status': r.status, 'request_id': r.headers.get('x-request-id'), 'request_timing_ms': r.request.timing,
                    'result': {k: body[k] for k in ['count', 'page', 'report_total', 'filtered_total', 'page_subtotal', 'read_only'] if k in body},
                    'rows': len(body.get('rows', []))})
    check(company + ':' + name + ':actual-200', r.status == 200)
    check(company + ':' + name + ':within-five-seconds', elapsed <= 5)
    return body

try:
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), headless=True)
        context = browser.new_context(viewport={'width': 1440, 'height': 1000}, reduced_motion='reduce')
        context.add_cookies([cookie]); del cookie
        page = context.new_page()
        page.on('pageerror', lambda e: errors.append(str(e)[:250]))
        for sample in samples:
            company, target = sample['company'], sample['filter']['target']
            params = [('tab', 'cash-flow'), ('end_month', '2026-11'), ('currency', sample['input']['currency']), ('company_ids[]', sample['scope']['ids'][0])]
            page.goto('http://127.0.0.1:8871/closing?' + urllib.parse.urlencode(params), wait_until='domcontentloaded', timeout=30000)
            check(company + ':authenticated-native-page', '/login' not in page.url)
            page.wait_for_function("() => document.querySelector('[data-closing][data-mounted=\"1\"]') && JSON.parse(document.querySelector('[data-closing-state]').textContent).ready", timeout=1800000)
            button = page.locator('[data-closing-target=' + json.dumps(target) + ']').first
            body = timed(page, company, 'item', '/closing/detail', lambda: button.click())
            check(company + ':report-total-parity', body['report_total'] == sample['expected'] == body['filtered_total'])
            if body['pages'] > 1:
                second = timed(page, company, 'page2', '/closing/detail', lambda: page.locator('[data-detail-page="2"]').click())
                check(company + ':page2-parity', second['page'] == 2 and second['report_total'] == body['report_total'] and bool(second['rows']))
            journal = timed(page, company, 'journal', '/closing/journal', lambda: page.locator('[data-closing-detail-results] [data-journal]').first.click())
            check(company + ':read-only-journal', journal['read_only'] is True and len(journal['rows']) >= 2)
            page.locator('#closing-detail-q').fill('FAROS_NONEXISTENT_JOURNAL_' + str(time.monotonic_ns()))
            empty = timed(page, company, 'search-empty', '/closing/detail', lambda: page.locator('[data-closing-detail-search] button').click())
            check(company + ':search-parity', empty['count'] == 0 and empty['report_total'] == body['report_total'] and empty['filtered_total'] == '0.0000')
            page.locator('#closing-detail-q').fill('')
            timed(page, company, 'search-reset', '/closing/detail', lambda: page.locator('[data-closing-detail-search] button').click())
            check(company + ':no-detail-error', page.locator('[data-closing-detail-error]').is_hidden())
            # Privacy masking changes capture DOM only, after actual response and
            # render measurements. No source/application/UI files are modified.
            page.evaluate("""() => {document.querySelectorAll('[data-closing-detail-results] tbody tr').forEach(r=>{r.cells[1].textContent='[COA disamarkan]';r.cells[3].textContent='[Referensi disamarkan]';});}""")
            page.locator('[data-closing-detail]').screenshot(path=str(OUT / (company.lower() + '-' + label + '-1440.png')))
            check(company + ':desktop-no-overflow', page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
            page.set_viewport_size({'width': 390, 'height': 1000})
            page.locator('[data-closing-detail]').screenshot(path=str(OUT / (company.lower() + '-' + label + '-390.png')))
            check(company + ':mobile-no-overflow', page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
            page.set_viewport_size({'width': 1440, 'height': 1000})
            (OUT / ('browser-progress-' + label + '.json')).write_text(json.dumps({'checks': checks, 'timings': timings}, indent=2))
            print(json.dumps({'company': company, 'status': 'RENDERED', 'max_seconds': max(t['elapsed_to_render_seconds'] for t in timings if t['company'] == company)}), flush=True)
        check('native-browser-no-script-error', not errors)
        # Close only this session through the standard application's logout.
        token = page.locator('meta[name="csrf-token"]').get_attribute('content')
        logout = context.request.post('http://127.0.0.1:8871/logout', form={'_token': token})
        check('own-engineering-session-logged-out', logout.status in [200, 302])
        context.close(); browser.close()
finally:
    (OUT / ('browser-' + label + '.json')).write_text(json.dumps({'checks': checks, 'timings': timings, 'script_errors': errors,
        'transport': 'real HTTP127.0.0.1:8871, native Chrome/Blade/Closing JS; no response/timer fixture',
        'authentication': 'own standard Laravel local session; existing authorized actor; no password/role changes',
        'target_discovery': str(target_file.relative_to(ROOT)),
        'financial_approval': False, 'official_sap_report_matched': False}, indent=2))
