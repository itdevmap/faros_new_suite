"""UI-01-only browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
import ast
import base64
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
MODE = 'before' if '--baseline' in sys.argv else 'first' if '--first' in sys.argv else 'review' if '--review' in sys.argv else 'after'
OUT = ROOT / 'docs/evidence/ui-01-v3/2026-11-16' / MODE
URL = 'http://127.0.0.1:8875'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
definitions = [n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
exec(compile(ast.Module(body=definitions, type_ignores=[]), '<existing-qa-transport>', 'exec'), globals())


def check(name, passed, detail=''):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL', 'detail': detail})


def wait(expression):
    for _ in range(240):
        if cdp.js(expression):
            return
        time.sleep(.025)
    raise RuntimeError('Timed out: ' + stage)


def click(selector):
    cdp.js('document.querySelector(' + json.dumps(selector) + ').click();true')


def value(selector, text, event='change'):
    cdp.js('(()=>{let e=document.querySelector(' + json.dumps(selector) + ');e.focus();e.value=' + json.dumps(text) + ';e.dispatchEvent(new Event(' + json.dumps(event) + ',{bubbles:true}));return true})()')


def snapshot(name, full=False):
    cdp.js('document.fonts.ready.then(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))).then(()=>true)')
    info = cdp.js("({width:innerWidth,height:innerHeight,pageHeight:document.documentElement.scrollHeight,overflow:document.documentElement.scrollWidth>innerWidth,title:document.querySelector('h1').innerText})")
    raw = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': full})
    (OUT / (name + '.png')).write_bytes(base64.b64decode(raw['data']))
    SCREENS.append({'file': name + '.png', **info})
    check('no_body_overflow_' + name, not info['overflow'], info)


server = browser = cdp = None
created = cleaned = False
failure = None
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
password = secrets.token_hex(18) + 'Qa1!'
email = 'ui01-v3-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8875)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8875', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-ui01-chrome-'))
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
    cdp.call('Emulation.setEmulatedMedia', {'features':[{'name':'prefers-reduced-motion','value':'reduce'}]})
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1672, 'height': 941, 'deviceScaleFactor': 1, 'mobile': False})
    cdp.call('Page.navigate', {'url': URL + '/login'})
    wait('!!document.querySelector("#email") && document.readyState==="complete"')
    value('#email', email, 'input'); value('#password', password, 'input')
    cdp.js("document.querySelector('form').requestSubmit();true")
    stage = 'dashboard'
    wait('location.pathname==="/dashboard" && !!document.querySelector("#premium-preview-data") && document.readyState==="complete"')
    if MODE == 'before':
        wait('!!document.querySelector("[data-chart-content] circle")')
        snapshot('01-dashboard-1672x941')
        check('original_five_kpis', cdp.js("document.querySelectorAll('.dashboard-kpis .premium-kpi').length===5"))
    else:
        wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")')
        snapshot('01-dashboard-1672x941')
        check('four_reference_kpis', cdp.js("document.querySelectorAll('.v3-kpi').length===4"))
        check('source_context_is_fixture_not_live', cdp.js("document.querySelector('[data-dashboard-v3]').innerText.includes('SIMULASI') && document.querySelector('[data-v3-source]').disabled && document.querySelector('[data-v3-company]').value==='PMO' && document.querySelector('[data-v3-source]').value==='local-fixture'"))
        geometry = cdp.js("Object.fromEntries(['sidebar','topbar','header','kpis','middle','bottom','chart','progress','budget','closing','alerts','activity'].map(n=>{let r=document.querySelector('[data-geometry='+n+']').getBoundingClientRect();return[n,{x:r.x,y:r.y,width:r.width,height:r.height}]}))")
        (OUT / 'geometry.json').write_text(json.dumps(geometry, indent=2), encoding='utf8')
        check('reference_sidebar_topbar_geometry', geometry['sidebar']['width'] == 268 and geometry['topbar']['height'] == 56, geometry)
        check('reference_fold_geometry', geometry['middle']['height']==288 and geometry['bottom']['y']==571 and geometry['budget']['height']==156 and geometry['closing']['height']==192 and geometry['bottom']['height']==358)
        check('all_reference_panels_in_941px_fold', cdp.js("document.documentElement.scrollHeight===941 && document.querySelector('[data-geometry=activity]').getBoundingClientRect().bottom<=941"))
        check('reference_chart_progress_and_bottom_composition', geometry['progress']['x'] > geometry['chart']['x'] and geometry['closing']['y'] > geometry['budget']['y'] and abs(geometry['alerts']['y'] - geometry['activity']['y']) < 2)
        click('[data-v3-chart-mode="ar"]')
        check('ar_chart_mode', cdp.js("document.querySelector('[data-v3-chart-mode=ar]').getAttribute('aria-pressed')==='true' && document.querySelector('[data-v3-chart] svg').getAttribute('aria-label').includes('Penerimaan AR')"))
        click('[data-v3-chart-mode="ap"]')
        check('ap_chart_mode', cdp.js("document.querySelector('[data-v3-chart] svg').getAttribute('aria-label').includes('Pembayaran AP')"))
        click('[data-v3-chart-mode="cash"]')
        value('[data-v3-chart-window]', '3')
        check('chart_window_filters_only_chart', cdp.js("document.querySelectorAll('[data-v3-chart-point]').length===3 && document.querySelectorAll('.v3-kpi').length===4"))
        value('[data-v3-chart-window]', '5')
        click('[data-v3-budget-toggle]')
        check('budget_detail_discloses_nulls_and_variance', cdp.js("!document.querySelector('#v3-budget-details').hidden && document.querySelector('#v3-budget-details').innerText.includes('Belum tersedia') && document.querySelector('#v3-budget-details').innerText.includes('−Rp 200.000.000')"))
        click('[data-v3-budget-toggle]')
        value('[data-v3-budget-week]', '2026-W47')
        check('future_actual_not_zero', cdp.js("document.querySelector('[data-v3-actual]').innerText==='Belum tersedia' && document.querySelector('[data-v3-absorption]').innerText==='Belum tersedia' && document.querySelector('[data-v3-budget-progress]').hidden"))
        snapshot('02-future-actual')
        value('[data-v3-budget-week]', '2026-W46')
        check('budget_absorption_and_remaining_correct', cdp.js("document.querySelector('[data-v3-absorption]').innerText==='85,7%' && document.querySelector('[data-v3-remaining]').innerText.includes('400.000.000')"))
        check('closing_no_fake_approval', cdp.js("document.querySelector('.v3-closing').innerText.includes('Belum diverifikasi') && !document.querySelector('.v3-closing input:not([disabled])')"))
        click('[data-v3-sidebar-toggle]')
        wait("Math.abs(document.querySelector('[data-v3-chart] svg').viewBox.baseVal.width-document.querySelector('[data-v3-chart]').clientWidth)<2")
        check('sidebar_collapses', cdp.js("document.querySelector('[data-dashboard-v3]').classList.contains('v3-collapsed') && document.querySelector('[data-v3-sidebar-toggle]').getAttribute('aria-expanded')==='false'"))
        click('[data-v3-sidebar-toggle]')
        click('[data-alerts-toggle]')
        check('notice_explains_simulation', cdp.js("!document.querySelector('[data-preview-notice]').hidden && document.querySelector('[data-preview-notice]').innerText.includes('SAP belum terhubung')"))
        click('[data-alerts-toggle]')
        click('[data-v3-profile-toggle]')
        check('profile_real_user_logout_form', cdp.js("!document.querySelector('#v3-profile-menu').hidden && document.querySelector('#v3-profile-menu').innerText.includes('UI Reviewer') && document.querySelector('#v3-profile-menu form').action.endsWith('/logout')"))
        cdp.js("document.querySelector('[data-dashboard-v3]').dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));true")
        check('profile_escape_and_focus', cdp.js("document.querySelector('#v3-profile-menu').hidden && document.activeElement.matches('[data-v3-profile-toggle]')"))
        stage = 'async states'
        cdp.js("window.originalFetch=fetch;window.fetchCount=0;window.fetch=(...a)=>{fetchCount++;return new Promise(r=>window.releaseFetch=()=>r(originalFetch(...a)))};true")
        click('[data-refresh-preview]')
        check('real_pending_and_disabled', cdp.js("document.querySelector('[data-refresh-preview]').disabled && document.querySelector('#premium-shell').getAttribute('aria-busy')==='true' && !document.querySelector('[data-request-status]').hidden"))
        click('[data-refresh-preview]'); check('single_flight', cdp.js('fetchCount===1'))
        cdp.js('releaseFetch();true')
        wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]") && !document.querySelector("[data-refresh-preview]").disabled')
        cdp.js('window.fetch=originalFetch;true')
        check('refresh_success', cdp.js("document.querySelector('[data-preview-toast]').innerText.includes('Tidak ada sinkronisasi SAP')"))
        click('[data-dismiss-toast]')
        cdp.js("window.fetch=()=>Promise.reject(new Error('QA network failure'));true")
        click('[data-refresh-preview]')
        wait('!!document.querySelector("[data-retry-preview]")')
        check('error_preserves_dashboard', cdp.js("document.querySelectorAll('.v3-kpi').length===4 && document.querySelector('[data-request-status]').classList.contains('error')"))
        snapshot('03-network-error')
        cdp.js('window.fetch=originalFetch;true'); click('[data-retry-preview]')
        wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]") && document.querySelector("[data-request-status]").hidden')
        check('retry_reinitializes_dashboard', True)
    stage = 'bank preservation'
    cdp.js('window.ui01Sentinel="same-document";true')
    click('.premium-nav[href$="/workspace/bank"]' if MODE == 'before' else '.v3-nav[href$="/workspace/bank"]')
    wait('location.pathname==="/workspace/bank" && !!document.querySelector("[data-allocation-total]") && !document.querySelector(".premium-shell-loading")')
    snapshot('04-bank-preserved-1672x941')
    check('bank_partial_navigation_and_old_layout', cdp.js("window.ui01Sentinel==='same-document' && !document.querySelector('[data-dashboard-v3]') && document.querySelector('.premium-sidebar').getBoundingClientRect().width===230"))
    click('.premium-nav[href$="/dashboard"]')
    wait('location.pathname==="/dashboard" && !document.querySelector(".premium-shell-loading")')
    if MODE != 'before':
        wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")')
        check('v3_remounts_from_bank', cdp.js("window.ui01Sentinel==='same-document' && document.querySelectorAll('.v3-kpi').length===4"))
        for width, height, mobile in [(1600,900,False),(1440,900,False),(1024,900,False),(390,844,True)]:
            stage = 'responsive ' + str(width)
            cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': mobile})
            snapshot('05-dashboard-' + str(width), full=True)
            check('exact_viewport_' + str(width), cdp.js('innerWidth') == width, cdp.js('({innerWidth,visualWidth:visualViewport.width,scrollWidth:document.documentElement.scrollWidth})'))
            check('chart_text_retains_readable_scale_' + str(width), cdp.js("Math.abs(document.querySelector('[data-v3-chart] svg').viewBox.baseVal.width-document.querySelector('[data-v3-chart]').clientWidth)<2"))
        check('mobile_hidden_sidebar_not_focusable', cdp.js("document.querySelector('#v3-sidebar').inert"))
        click('[data-v3-sidebar-toggle]')
        check('mobile_sidebar_opens', cdp.js("document.querySelector('[data-dashboard-v3]').classList.contains('v3-mobile-open')"))
        click('[data-v3-sidebar-scrim]')
        check('mobile_sidebar_dismisses', cdp.js("!document.querySelector('[data-dashboard-v3]').classList.contains('v3-mobile-open')"))
        check('touch_controls_usable', cdp.js("[...document.querySelectorAll('[data-v3-chart-mode]')].every(x=>x.getBoundingClientRect().height>=32)"))
        stage = 'foundation preservation'
        cdp.call('Page.navigate', {'url': URL + '/workspace/statements'})
        wait('!!document.querySelector(".module-tabs") && document.readyState==="complete"')
        check('UI02_not_implemented', cdp.js("!document.querySelector('#premium-shell') && document.querySelectorAll('.module-tabs a').length===6 && document.querySelector('.empty-state').innerText.includes('belum tersedia')"))
except Exception as error:
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_js_runtime_errors', not ERRORS, ERRORS)
        check('no_remote_or_business_requests', all(u.startswith(URL + '/') for u in REQUESTS) and not any(any(t in u for t in ['/approve','/reconcile','/sap/sync']) for u in REQUESTS), sorted(set(REQUESTS)))
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server:
        server.terminate();server.wait(timeout=10);log.close()
    if created:
        cleaned = php("$u=App\\Models\\User::where('email','" + email + "')->first();if($u){Illuminate\\Support\\Facades\\DB::table('auth_events')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->delete();}echo json_encode(['cleaned'=>!App\\Models\\User::where('email','" + email + "')->exists()]);")['cleaned']
    result = {'scope':'UI-01 V3 only','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'synthetic_qa_cleaned':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','synthetic_qa_cleaned']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
