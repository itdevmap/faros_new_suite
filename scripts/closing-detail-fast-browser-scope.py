"""Native group detail through global, available-combined and each SAP context."""
from pathlib import Path
from decimal import Decimal
import ast, datetime, json, os, re, subprocess, sys, time, urllib.parse
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-23/detail-fast-01'
label = sys.argv[1] if len(sys.argv) == 2 else ''
assert not label or re.fullmatch(r'[a-z0-9-]+', label)
result_file = OUT / ('browser-scope' + ('-' + label if label else '') + '.json')
assert not result_file.exists()
tasks = json.loads((OUT / 'global-current.json').read_text())['tasks']
available = json.loads((OUT / 'available-initial.json').read_text())['tasks'][0]
checks, timings, errors = [], [], []
# Share only the two timing/assertion function definitions; importing the
# baseline executable would run another browser/session.
tree = ast.parse((ROOT / 'scripts/closing-detail-fast-browser.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name in ['check', 'timed']], type_ignores=[]), '<shared-native-timing>', 'exec'), globals())

def load(page, t):
    query = [('tab', 'cash-flow'), ('end_month', t['input']['end_month']), ('currency', t['input']['currency'])]
    query += [('company_ids[]', i) for i in t['scope']['ids']]
    page.goto('http://127.0.0.1:8871/closing?' + urllib.parse.urlencode(query), wait_until='domcontentloaded', timeout=30000)
    check(t['company'] + ':authenticated', '/login' not in page.url)
    page.wait_for_function("() => document.querySelector('[data-closing][data-mounted=\"1\"]') && JSON.parse(document.querySelector('[data-closing-state]').textContent).ready", timeout=1800000)

try:
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), headless=True)
        context = browser.new_context(viewport={'width': 1440, 'height': 1000}, reduced_motion='reduce')
        cookie = json.loads(subprocess.check_output(['php', str(ROOT / 'scripts/closing-detail-fast-session.php'), '4'], cwd=ROOT))
        context.add_cookies([cookie]); del cookie
        page = context.new_page(); page.on('pageerror', lambda e: errors.append(str(e)[:250]))
        totals = {}
        for t in tasks:
            load(page, t)
            d = timed(page, t['company'], 'global-operating-group', '/closing/detail', lambda: page.locator('[data-closing-target="group:operating"]').first.click())
            totals[t['company']] = Decimal(d['report_total'])
        load(page, available)
        d = timed(page, 'AVAILABLE_COMBINED', 'operating-group', '/closing/detail', lambda: page.locator('[data-closing-target="group:operating"]').first.click())
        check('combined-equals-available-individual-sum', Decimal(d['report_total']) == sum(totals.values()))
        check('combined-has-every-selected-company', {int(c['company_id']) for c in d['per_company']} == set(available['scope']['ids']))
        page.locator('#closing-detail-q').fill('FAROS_GROUP_NO_MATCH_' + str(time.monotonic_ns()))
        empty = timed(page, 'AVAILABLE_COMBINED', 'search-empty', '/closing/detail', lambda: page.locator('[data-closing-detail-search] button').click())
        check('combined-search-parity', empty['report_total'] == d['report_total'] and empty['count'] == 0 and empty['filtered_total'] == '0.0000')
        sap_tasks = json.loads((OUT / 'sap-initial.json').read_text())['tasks']
        for t in sap_tasks:
            token = page.locator('meta[name="csrf-token"]').get_attribute('content')
            r = context.request.post('http://127.0.0.1:8871/context/source', form={'_token': token, 'source_choice': 'sap:' + str(t['scope']['source_id']), 'return_page': 'closing', 'return_tab': 'cash-flow'}, max_redirects=0)
            check(t['company'] + ':own-session-global-apply', r.status == 302)
            load(page, t)
            d = timed(page, t['company'], 'sap-operating-group', '/closing/detail', lambda: page.locator('[data-closing-target="group:operating"]').first.click())
            check(t['company'] + ':context-parity', Decimal(d['report_total']) == totals[t['company']])
            check(t['company'] + ':only-selected-source', all(row['source_id'] == t['scope']['source_id'] for row in d['rows']))
        check('scope-native-browser-no-script-errors', not errors)
        token = page.locator('meta[name="csrf-token"]').get_attribute('content')
        context.request.post('http://127.0.0.1:8871/logout', form={'_token': token})
        context.close(); browser.close()
finally:
    result_file.write_text(json.dumps({'checks': checks, 'timings': timings, 'script_errors': errors,
        'transport': 'Real loopback HTTP and native browser, no response/timer fixtures', 'official_sap_report_matched': False,
        'scope': 'Explicit available-source selection only, missing PTI is not silently included or eliminated'}, indent=2))
