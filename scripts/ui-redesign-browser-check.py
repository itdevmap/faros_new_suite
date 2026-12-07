"""QA for the two premium views; reuses the existing local CDP transport without running its old suite."""
import ast
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/ui-redesign/2026-11-16/after'
URL = 'http://127.0.0.1:8874'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
# Import only definitions, not the Phase 1 helper's top-level setup/tests/cleanup.
transport = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
definitions = [node for node in transport.body if isinstance(node, (ast.Import, ast.ImportFrom)) or isinstance(node, ast.ClassDef) and node.name == 'CDP' or isinstance(node, ast.FunctionDef) and node.name == 'php']
exec(compile(ast.Module(body=definitions, type_ignores=[]), '<existing-local-qa-transport>', 'exec'), globals())


def check(name, passed, detail=''):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL', 'detail': detail})


def wait(expression):
    for _ in range(200):
        if cdp.js(expression):
            return
        time.sleep(.025)
    raise RuntimeError('Timed out waiting for ' + stage)


def click(selector):
    cdp.js('document.querySelector(' + json.dumps(selector) + ').click();true')


def value(selector, text, event='input'):
    cdp.js('(()=>{const el=document.querySelector(' + json.dumps(selector) + ');el.focus();el.value=' + json.dumps(text) + ';el.dispatchEvent(new Event(' + json.dumps(event) + ',{bubbles:true}));return true})()')


def snapshot(name):
    cdp.js('document.fonts.ready.then(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(true)))))')
    info = cdp.js("({width:innerWidth,overflow:document.documentElement.scrollWidth>innerWidth,title:document.querySelector('h1').innerText,body:getComputedStyle(document.body).backgroundColor})")
    data = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': True})
    (OUT / (name + '.png')).write_bytes(base64.b64decode(data['data']))
    SCREENS.append({'file': name + '.png', **info})
    check('no_page_overflow_' + name, not info['overflow'], info)


server = browser = cdp = None
created = False
failure = None
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
password = secrets.token_hex(18) + 'Qa1!'
email = 'premium-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8874)) == 0:
            raise RuntimeError('QA port occupied; refusing to reuse another process.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing local Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'Reviewer UI','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    environment = os.environ.copy()
    environment['APP_ENV'], environment['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8874', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=environment, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server stopped before readiness.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-premium-chrome-'))
    browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if (profile / 'DevToolsActivePort').exists():
            break
        time.sleep(.1)
    port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1672, 'height': 1000, 'deviceScaleFactor': 1, 'mobile': False})
    cdp.call('Page.navigate', {'url': URL + '/login'})
    wait('!!document.querySelector("#email") && document.readyState==="complete"')
    value('#email', email)
    value('#password', password)
    cdp.js("document.querySelector('form').requestSubmit();true")
    stage = 'dashboard render'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-chart-content] circle")')
    check('dashboard_five_kpis', cdp.js("document.querySelectorAll('.dashboard-kpis .premium-kpi').length===5"))
    check('local_preview_disclosure', cdp.js("document.querySelector('.preview-disclosure').innerText.includes('SIMULASI LOKAL') && document.querySelector('.premium-source').innerText.includes('SAP belum terhubung')"))
    snapshot('01-dashboard-desktop')
    stage = 'dashboard null actual'
    value('[data-budget-week]', '2026-W47', 'change')
    check('future_budget_actual_not_zero', cdp.js("[...document.querySelectorAll('[data-budget-body] tr')].slice(0,3).every(r=>r.cells[2].innerText==='Belum tersedia'&&r.cells[3].innerText==='Belum tersedia')"))
    snapshot('02-dashboard-future-actual')
    click('[data-chart-mode="ar"]')
    check('chart_mode_accessible', cdp.js("document.querySelector('[data-chart-mode=ar]').getAttribute('aria-pressed')==='true' && document.querySelector('[data-cash-chart] svg').getAttribute('aria-label').includes('Penerimaan AR')"))
    click('[data-chart-mode="cash"]')
    value('[data-budget-week]', '2026-W46', 'change')
    cdp.js('window.premiumQaSentinel="retained";true')
    stage = 'bank navigation'
    click('.premium-nav[href$="/workspace/bank"]')
    wait('location.pathname==="/workspace/bank" && !!document.querySelector("[data-allocation-total]") && !document.querySelector(".premium-shell-loading")')
    check('premium_navigation_without_reload', cdp.js('window.premiumQaSentinel==="retained"'))
    check('first_row_allocation_total', cdp.js("document.querySelector('[data-allocation-total]').innerText==='Rp 75.000.000' && document.querySelector('[data-allocation-remaining]').innerText==='Rp 0'"))
    check('financial_actions_disabled', cdp.js("document.querySelector('[aria-describedby=approval-unavailable]').disabled && [...document.querySelectorAll('.bank-actionbar button')].find(x=>x.innerText.includes('Tandai Review')).disabled"))
    snapshot('03-bank-desktop')
    stage = 'candidate selection'
    click('[data-select-transaction="SIM-BANK-3"]')
    check('selected_supplier_candidate', cdp.js("document.querySelector('[data-matching-detail]').innerText.includes('OP-000789') && document.querySelector('[data-allocation-total]').innerText==='Rp 120.000.000' && !document.querySelector('[data-matching-detail]').innerText.includes('AR-001234')"))
    stage = 'no candidate state'
    value('[data-bank-status]', 'Unmatched', 'change')
    check('no_candidate_is_honest_empty_state', cdp.js("document.querySelector('[data-matching-detail]').innerText.includes('Belum ada kandidat') && document.querySelector('[data-confidence]').hidden && document.querySelector('[data-save-scenario]').disabled"))
    snapshot('04-bank-no-candidate')
    stage = 'empty search'
    value('[data-bank-query]', 'no-matching-fixture-xyz')
    check('empty_filter_and_no_selection', cdp.js("!document.querySelector('[data-bank-empty]').hidden && document.querySelector('[data-selected-count]').innerText==='0'"))
    snapshot('05-bank-empty-filter')
    click('[data-reset-filters]')
    value('[data-bank-query]', 'TRFABC')
    check('search_retains_keyboard_focus', cdp.js("document.activeElement===document.querySelector('[data-bank-query]') && document.querySelectorAll('[data-bank-rows] tr').length===1"))
    click('[data-reset-filters]')
    stage = 'pagination'
    value('[data-bank-page-size]', '5', 'change')
    click('[data-page-next]')
    check('client_fixture_pagination', cdp.js("document.querySelectorAll('[data-bank-rows] tr').length===3 && document.querySelector('[data-page-number]').innerText==='2'"))
    click('[data-page-prev]')
    value('[data-bank-page-size]', '8', 'change')
    stage = 'allocation boundaries'
    for invalid in ['-1', '1.5', '', '25000001']:
        value('[data-allocation="AR-001234"]', invalid)
        check('invalid_allocation_' + repr(invalid), cdp.js("!document.querySelector('#allocation-error').hidden && document.querySelector('[data-save-scenario]').disabled && document.querySelector('[data-allocation=\"AR-001234\"]').getAttribute('aria-invalid')==='true'"))
    snapshot('06-bank-invalid-allocation')
    value('[data-allocation="AR-001234"]', '20000000')
    check('partial_allocation_shows_remaining', cdp.js("document.querySelector('[data-allocation-total]').innerText==='Rp 70.000.000' && document.querySelector('[data-allocation-remaining]').innerText==='Rp 5.000.000' && document.querySelector('[aria-describedby=approval-unavailable]').disabled"))
    snapshot('07-bank-partial-allocation')
    value('[data-allocation="AR-001234"]', '25000000')
    stage = 'storage failure'
    cdp.js("window.qaOriginalSetItem=Storage.prototype.setItem;Storage.prototype.setItem=function(){throw new Error('QA storage denied')};true")
    click('[data-save-scenario]')
    check('storage_error_feedback', cdp.js("document.querySelector('[data-preview-toast]').classList.contains('error') && !document.querySelector('[data-save-scenario]').disabled"))
    cdp.js('Storage.prototype.setItem=window.qaOriginalSetItem;true')
    stage = 'local save and double click'
    click('[data-save-scenario]')
    click('[data-save-scenario]')
    check('scenario_stays_in_browser', cdp.js("JSON.parse(sessionStorage.getItem('faros.premium.synthetic-scenario.v1')).status==='LOCAL_SCENARIO_ONLY' && document.querySelector('[data-preview-toast]').innerText.includes('sudah tersimpan')"))
    click('[data-dismiss-toast]')
    check('feedback_can_be_dismissed', cdp.js("document.querySelector('[data-preview-toast]').hidden"))
    click('[data-detail-tab="history"]')
    check('idempotent_local_save', cdp.js("document.querySelectorAll('.local-history li').length===1"))
    click('[data-detail-tab="allocation"]')
    click('[data-invoice-check="AR-001236"]')
    check('invoice_checkbox_retains_focus', cdp.js("document.activeElement.dataset.invoiceCheck==='AR-001236' && document.querySelector('[data-allocation-remaining]').innerText==='Rp 20.000.000'"))
    click('[data-invoice-check="AR-001236"]')
    click('[data-detail-tab="evidence"]')
    check('evidence_provenance_not_fake_live', cdp.js("document.querySelector('.evidence-list').innerText.includes('demo/public/app.js') && document.querySelector('.evidence-list').innerText.includes('Tidak ada pembacaan SAP live')"))
    click('[data-detail-tab="confidence"]')
    check('explainable_illustrative_confidence', cdp.js("document.querySelectorAll('.confidence-reasons li').length===3 && document.querySelector('.matching-detail-content').innerText.includes('ilustratif')"))
    click('[data-detail-tab="allocation"]')
    stage = 'async single flight'
    cdp.js("window.qaOriginalFetch=window.fetch;window.qaFetchCount=0;window.fetch=(...args)=>{window.qaFetchCount++;return new Promise(resolve=>{window.qaReleaseFetch=()=>resolve(window.qaOriginalFetch(...args))})};true")
    click('[data-refresh-preview]')
    check('pending_state_disables_refresh', cdp.js("!!document.querySelector('.premium-shell-loading') && document.querySelector('[data-refresh-preview]').disabled && !document.querySelector('[data-request-status]').hidden"))
    click('[data-refresh-preview]')
    check('no_double_refresh_request', cdp.js('window.qaFetchCount===1'))
    cdp.js('window.qaReleaseFetch();true')
    wait('!document.querySelector(".premium-shell-loading") && !document.querySelector("[data-refresh-preview]").disabled')
    cdp.js('window.fetch=window.qaOriginalFetch;true')
    check('refresh_success_is_truthful', cdp.js("document.querySelector('[data-preview-toast]').innerText.includes('Tidak ada sinkronisasi SAP')"))
    stage = 'async error and retry'
    cdp.js("window.fetch=()=>Promise.reject(new Error('QA network failure'));true")
    click('[data-refresh-preview]')
    wait('!!document.querySelector("[data-retry-preview]") && !document.querySelector(".premium-shell-loading")')
    check('async_error_keeps_previous_data', cdp.js("document.querySelectorAll('[data-bank-rows] tr').length===8 && document.querySelector('[data-request-status]').classList.contains('error')"))
    snapshot('08-bank-request-error')
    cdp.js('window.fetch=window.qaOriginalFetch;true')
    click('[data-retry-preview]')
    wait('!document.querySelector(".premium-shell-loading") && document.querySelector("[data-request-status]").hidden')
    check('retry_recovers', True)
    stage = 'browser history'
    click('.premium-nav[href$="/dashboard"]')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-cash-chart]")')
    click('.premium-nav[href$="/workspace/bank"]')
    wait('location.pathname==="/workspace/bank" && !!document.querySelector("[data-bank-rows]")')
    cdp.js('window.history.back();true')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-cash-chart]") && !document.querySelector(".premium-shell-loading")')
    check('back_navigation', cdp.js('window.premiumQaSentinel==="retained"'))
    stage = 'mobile dashboard'
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 390, 'height': 844, 'deviceScaleFactor': 1, 'mobile': True})
    snapshot('09-dashboard-mobile')
    click('.premium-nav[href$="/workspace/bank"]')
    wait('location.pathname==="/workspace/bank" && !!document.querySelector("[data-allocation-total]")')
    snapshot('10-bank-mobile')
    check('mobile_tables_scroll_locally', cdp.js("[...document.querySelectorAll('.premium-table-scroll')].some(x=>x.scrollWidth>x.clientWidth) && document.documentElement.scrollWidth===innerWidth"))
    stage = 'out of scope view'
    cdp.call('Page.navigate', {'url': URL + '/workspace/working-capital'})
    wait('!!document.querySelector(".module-tabs") && document.readyState==="complete"')
    check('other_module_layout_unchanged', cdp.js("!document.querySelector('#premium-shell') && ![...document.querySelectorAll('link')].some(l=>l.href.includes('premium.css')) && document.querySelectorAll('.module-tabs a').length===9"))
    check('no_business_mutation_requests', all(not any(token in url for token in ['/approve', '/reconcile', '/sap/sync']) for url in REQUESTS))
except Exception as error:
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_js_runtime_errors', not ERRORS, ERRORS)
        check('app_requests_remain_loopback', all(url.startswith(URL + '/') for url in REQUESTS), sorted(set(REQUESTS)))
        try:
            cdp.call('Browser.close')
        except Exception:
            pass
    if browser:
        try:
            browser.wait(timeout=10)
        except subprocess.TimeoutExpired:
            browser.terminate();browser.wait(timeout=10)
    if server:
        server.terminate();server.wait(timeout=10);log.close()
    if created:
        php("$u=App\\Models\\User::where('email','" + email + "')->first();if($u){Illuminate\\Support\\Facades\\DB::table('auth_events')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->delete();} echo json_encode(['qa_removed'=>true]);")
    result = {'scope': 'Dashboard and Bank presentation only; synthetic testing identity', 'checks': CHECKS, 'summary': {status: sum(c['status'] == status for c in CHECKS) for status in ['PASS', 'FAIL']}, 'screenshots': SCREENS, 'failure': failure, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)), 'synthetic_qa_cleaned': created}
    (OUT / 'browser-results.json').write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf8')
    print(json.dumps({'summary': result['summary'], 'screenshots': len(SCREENS), 'failure': failure, 'processes_stopped': result['processes_stopped']}, ensure_ascii=False))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
