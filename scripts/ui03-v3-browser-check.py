"""UI-03-only browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/ui-03-v3/2026-11-16' / MODE
URL = 'http://127.0.0.1:8877'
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
email = 'ui03-v3-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8877)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8877', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-ui03-chrome-'))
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
    stage = 'protected pages and baseline'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')
    snapshot('01-dashboard-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements'})
    wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && document.querySelector("[data-st-page-image]").complete && document.querySelector("[data-st-page-image]").naturalWidth>0')
    snapshot('02-statements-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/bank'})
    if MODE=='before':
        wait('!!document.querySelector("[data-allocation-total]") && document.readyState==="complete"')
        snapshot('03-bank-1672x941')
    else:
        wait('!!document.querySelector("[data-bank-v3][data-ready=true]")')
        snapshot('03-bank-1672x941')
        geometry=cdp.js("Object.fromEntries(['.bk-workspace','.bk-mutation','.bk-candidate-grid','.bk-allocation','.bk-remaining','.bk-journal','.bk-detail-actions','.bk-insight-box','.bk-quality','.bk-candidate-note','.bk-candidates label'].map(n=>{let e=document.querySelector(n),r=e.getBoundingClientRect(),s=getComputedStyle(e);return[n,{x:r.x,y:r.y,width:r.width,height:r.height,padding:s.padding,margin:s.margin,lineHeight:s.lineHeight}]}))")
        (OUT/'geometry.json').write_text(json.dumps(geometry,indent=2),encoding='utf8')
        check('four_kpis_five_canonical_tabs_three_columns',cdp.js('document.querySelectorAll(".bk-kpis .v3-kpi").length===4&&document.querySelectorAll(".bk-tabs a").length===5&&getComputedStyle(document.querySelector(".bk-workspace")).gridTemplateColumns.split(" ").length===3'))
        check('source_counts_separate_transfer_unknown_duplicates',cdp.js('document.querySelector(".bk-quality-ring").innerText==="37,5%"&&document.querySelector(".bk-kpis").innerText.includes("Rp 12.500.000")&&document.querySelector(".bk-duplicate").innerText.includes("Belum diperiksa")&&document.querySelector(".bk-kpis").innerText.includes("1 transfer")'))
        check('initial_partial_allocation_and_remaining',cdp.js('document.querySelectorAll("[data-bk-amount]").length===2&&document.querySelector("[data-bk-total]").innerText==="Rp 55.000.000"&&document.querySelector("[data-bk-remaining]").innerText==="Rp 20.000.000"'))
        check('default_actions_visible_at_reference_fold',cdp.js('document.documentElement.scrollHeight===941&&document.querySelector(".bk-detail-actions").getBoundingClientRect().bottom<=document.querySelector(".bk-detail").getBoundingClientRect().bottom-8'))
        check('real_financial_actions_disabled',cdp.js('document.querySelectorAll(".bk-detail-actions button[disabled]").length===2&&document.querySelector(".bk-evidence button").disabled&&document.querySelector(".bk-transactions .v3-card-heading button").disabled'))
        click('[data-bk-add]')
        check('multiple_allocation_no_payment_double_count',cdp.js('document.querySelectorAll("[data-bk-amount]").length===3&&document.querySelector("[data-bk-total]").innerText==="Rp 75.000.000"&&document.querySelector("[data-bk-remaining]").innerText==="Rp 0"&&document.querySelector("[data-bk-remaining-note]").innerText.includes("bukan status Matched")&&document.querySelector("[data-bk-select=SIM-BANK-1]").innerText.includes("Perlu Review")'))
        click('[data-bk-document="AR-001234"]')
        check('evidence_link_has_truthful_unavailable_feedback',cdp.js('document.querySelector("[data-bk-feedback]").innerText.includes("Bukti SAP asli belum tersedia")'))
        click('[data-bk-save]');click('[data-bk-save]')
        check('local_save_idempotent_no_financial_write',cdp.js('JSON.parse(sessionStorage.getItem("faros.premium.synthetic-scenario.v1")).status==="LOCAL_SCENARIO_ONLY"&&document.querySelector("[data-bk-feedback]").innerText.includes("tidak digandakan")&&document.querySelector(".bk-local-history summary").innerText.includes("(1)")'))
        for invalid,expected in [('', 'kosong bukan nol'),('-1','rupiah bulat'),('0.5','rupiah bulat'),('25000001','melebihi outstanding'),('9007199254740992','aritmetika aman')]:
            value('[data-bk-amount="AR-001234"]',invalid,'input')
            check('invalid_allocation_'+(invalid or 'blank'),cdp.js('document.querySelector("[data-bk-save]").disabled&&document.querySelector("[data-bk-allocation-error]").innerText.includes('+json.dumps(expected)+')&&document.querySelector("[data-bk-total]").innerText==="Tidak valid"'))
        snapshot('04-invalid-allocation')
        value('[data-bk-amount="AR-001234"]','25000000','input')
        click('[data-bk-remove="AR-001236"]')
        check('remove_allocation_updates_remaining',cdp.js('document.querySelectorAll("[data-bk-amount]").length===2&&document.querySelector("[data-bk-remaining]").innerText==="Rp 20.000.000"'))
        cdp.js('window.originalSetItem=Storage.prototype.setItem;Storage.prototype.setItem=function(){throw new Error("QA storage unavailable")};true')
        click('[data-bk-save]')
        check('storage_error_no_false_success',cdp.js('document.querySelector("[data-bk-feedback]").classList.contains("error")&&document.querySelector("[data-bk-feedback]").innerText.includes("gagal disimpan")&&!document.querySelector("[data-bk-save]").disabled&&document.querySelector(".bk-local-history summary").innerText.includes("(1)")'))
        cdp.js('Storage.prototype.setItem=originalSetItem;window.bankChecks=null;import("/js/bank-v3.js").then(m=>{const t={amount:100},c={invoices:[{id:"A",outstanding:100},{id:"B",outstanding:100}]};window.bankChecks={overBank:m.validateScenario(t,c,[["A","60"],["B","60"]]).error,duplicate:m.validateScenario(t,c,[["A","40"],["A","40"]]).error,foreign:m.validateScenario(t,c,[["FOREIGN","40"]]).error,missing:m.validateScenario(t,null,[]).total,zero:m.validateScenario(t,c,[["A","0"]]).total};});true')
        wait('window.bankChecks!==null')
        check('presentation_guards_over_bank_duplicate_foreign_missing_zero',cdp.js('bankChecks.overBank.includes("melebihi nominal mutasi")&&bankChecks.duplicate.includes("dua kali")&&bankChecks.foreign.includes("tidak termasuk")&&bankChecks.missing===null&&bankChecks.zero===0'))
        click('[data-bk-select="SIM-BANK-7"]')
        check('holding_no_invented_candidate_or_stale_amount',cdp.js('document.querySelectorAll("[data-bk-amount]").length===0&&document.querySelector("[data-bk-save]").disabled&&document.querySelector("[data-bk-detail]").innerText.includes("Belum ada kandidat")&&!document.querySelector("[data-bk-detail]").innerText.includes("AR-001234")&&document.querySelector("[data-bk-remaining]").innerText==="Belum tersedia"'))
        snapshot('05-holding-no-candidate')
        click('[data-bk-select="SIM-BANK-3"]');click('[data-bk-add]');click('[data-bk-add]');click('[data-bk-add]')
        check('outgoing_uses_absolute_amount_and_ap_candidates',cdp.js('document.querySelectorAll("[data-bk-amount]").length===3&&document.querySelector("[data-bk-total]").innerText==="Rp 120.000.000"&&document.querySelector("[data-bk-remaining]").innerText==="Rp 0"&&!document.querySelector("[data-bk-detail]").innerText.includes("AR-001234")'))
        snapshot('06-outgoing-allocation')
        value('[data-bk-query]','no-local-record-xyz','input')
        check('debounced_search_busy_state',cdp.js('document.querySelector("[data-bk-list]").getAttribute("aria-busy")==="true"'))
        wait('!document.querySelector("[data-bk-empty]").hidden')
        check('empty_clears_detail_and_retains_search_focus',cdp.js('document.querySelectorAll("[data-bk-select]").length===0&&document.querySelectorAll("[data-bk-amount]").length===0&&document.querySelector("[data-bk-detail]").innerText.includes("Pilih mutasi")&&document.activeElement.matches("[data-bk-query]")'))
        snapshot('07-empty-search');click('[data-bk-reset]')
        click('[data-bk-filter-toggle]');value('[data-bk-status]','Review');value('[data-bk-direction]','in');value('[data-bk-from]','2026-10-07');value('[data-bk-to]','2026-10-08')
        check('combined_status_direction_date_filters',cdp.js('document.querySelectorAll("[data-bk-select]").length===2&&!!document.querySelector("[data-bk-select=SIM-BANK-7]")'))
        value('[data-bk-from]','2026-10-09')
        check('reversed_date_range_explicit_error',cdp.js('document.querySelectorAll("[data-bk-select]").length===0&&document.querySelector("[data-bk-feedback]").innerText.includes("Rentang tanggal tidak valid")'))
        cdp.js('document.querySelector("[data-bk-filters]").reset();true')
        value('[data-bk-page-size]','5');click('[data-bk-next]')
        check('pagination_and_selection_follow_visible_page',cdp.js('document.querySelectorAll("[data-bk-select]").length===3&&document.querySelector("[data-bk-page-number]").innerText==="2"&&document.querySelector("[data-bk-select][aria-pressed=true]").dataset.bkSelect==="SIM-BANK-6"'))
        click('[data-bk-prev]');cdp.js('document.querySelector("[data-bk-filters]").reset();window.ui03Sentinel="same-document";true')
        stage='canonical tabs and transfers'
        click('[data-bk-tab="Transfer"]');wait('!!document.querySelector("[data-bank-v3][data-ready=true]")&&!!document.querySelector("[data-bk-transfer-content]")&&!document.querySelector(".premium-shell-loading")')
        check('transfer_tab_partial_navigation_and_interbank_example',cdp.js('window.ui03Sentinel==="same-document"&&document.querySelector("[data-bk-transfer-content]").innerText.includes("TRFINT001")&&document.querySelector("[data-bk-transfer-content]").innerText.includes("Rp 100.000.000")'))
        click('[data-bk-transfer="company"]')
        check('intercompany_separate_no_assumed_approved_funding',cdp.js('document.querySelector("[data-bk-transfer-content]").innerText.includes("HLDPMO01")&&document.querySelector("[data-bk-transfer-content]").innerText.includes("Rp 200.000.000")&&document.querySelector("[data-bk-transfer-content]").innerText.includes("belum diverifikasi")'))
        snapshot('08-intercompany-example')
        for tab in ['Selisih & Issue','Bank-to-GL','Laporan']:
            click('[data-bk-tab="'+tab+'"]');wait('!!document.querySelector("[data-bank-v3][data-ready=true]")&&!!document.querySelector(".bk-secondary")&&!document.querySelector(".premium-shell-loading")')
            check('honest_unavailable_'+tab,cdp.js('document.querySelector(".bk-secondary").innerText.includes("belum tersedia")&&document.querySelectorAll(".bk-secondary button:not([disabled])").length===0'))
        snapshot('09-no-approved-report')
        click('[data-bk-tab="Matching"]');wait('!!document.querySelector("[data-bank-v3][data-ready=true]")&&!!document.querySelector("[data-bk-list]")&&!document.querySelector(".premium-shell-loading")')
        stage='partial navigation and async states'
        click('.v3-nav[href$="/dashboard"]');wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        check('bank_dashboard_without_reload',cdp.js('window.ui03Sentinel==="same-document"'))
        click('.v3-nav[href$="/workspace/statements"]');wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        check('statements_still_mounts_without_reload',cdp.js('window.ui03Sentinel==="same-document"&&document.querySelectorAll("[data-st-email-rows] tr").length===8'))
        click('.v3-nav[href$="/workspace/bank"]');wait('!!document.querySelector("[data-bank-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        cdp.js('window.originalFetch=fetch;window.fetchCount=0;window.fetch=(...a)=>{fetchCount++;return new Promise(r=>window.releaseFetch=()=>r(originalFetch(...a)))};true')
        click('.v3-refresh');check('actual_get_pending_loading_disabled',cdp.js('document.querySelector("#premium-shell").getAttribute("aria-busy")==="true"&&document.querySelector(".v3-refresh").disabled&&!document.querySelector("[data-request-status]").hidden'))
        click('.v3-refresh');check('single_flight_no_double_request',cdp.js('fetchCount===1'))
        cdp.js('releaseFetch();true');wait('!!document.querySelector("[data-bank-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');cdp.js('window.fetch=originalFetch;true')
        check('refresh_success_truthful_no_sap_sync',cdp.js('document.querySelector("[data-preview-toast]").innerText.includes("Tidak ada sinkronisasi SAP")'));click('[data-dismiss-toast]')
        cdp.js('window.fetch=()=>Promise.reject(new Error("QA request denied"));true');click('.v3-refresh')
        wait('!!document.querySelector("[data-retry-preview]")&&!document.querySelector(".premium-shell-loading")')
        check('error_keeps_previous_records_and_reenables_refresh',cdp.js('document.querySelectorAll("[data-bk-select]").length===8&&!document.querySelector(".v3-refresh").disabled&&document.querySelector("[data-request-status]").classList.contains("error")'))
        snapshot('10-request-error');cdp.js('window.fetch=originalFetch;true');click('[data-retry-preview]')
        wait('!!document.querySelector("[data-bank-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('retry_recovers',True)
        click('[data-dismiss-toast]')
        stage='responsive and shared shell'
        click('[data-v3-sidebar-toggle]');check('desktop_sidebar_collapses',cdp.js('document.querySelector("#v3-sidebar").getBoundingClientRect().width===78'))
        click('[data-v3-sidebar-toggle]')
        click('[data-v3-profile-toggle]');check('actual_profile_popover',cdp.js('!document.querySelector("#v3-profile-menu").hidden&&document.querySelector("#v3-profile-menu").innerText.includes("UI Reviewer")'))
        click('[data-v3-profile-toggle]');click('[data-bk-guide]');check('inline_reconciliation_guide',cdp.js('!document.querySelector("[data-bk-guide-text]").hidden'));click('[data-bk-guide]')
        for width,height,mobile in [(1600,900,False),(1440,900,False),(1024,900,False),(390,844,True)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':mobile})
            snapshot('11-bank-'+str(width),full=True)
            check('exact_viewport_'+str(width),cdp.js('innerWidth')==width)
        check('mobile_hidden_navigation_inert',cdp.js('document.querySelector("#v3-sidebar").inert'))
        click('[data-v3-sidebar-toggle]');check('mobile_drawer_opens',cdp.js('!document.querySelector("#v3-sidebar").inert&&document.querySelector("#premium-shell").classList.contains("v3-mobile-open")'))
        click('[data-v3-sidebar-scrim]');check('mobile_drawer_closes',cdp.js('document.querySelector("#v3-sidebar").inert'))
        cdp.call('Page.navigate',{'url':URL+'/workspace/ar'});wait('!!document.querySelector(".empty-state")&&document.readyState==="complete"')
        check('UI04_and_later_unchanged_foundation',cdp.js('!document.querySelector("#premium-shell")&&!document.querySelector("[data-bank-v3]")'))
except Exception as error:
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_js_runtime_errors', not ERRORS, ERRORS)
        check('no_remote_or_business_requests', all(u.startswith(URL + '/') or u.startswith('blob:'+URL+'/') or u.startswith('chrome-extension:') or u.startswith('data:image/svg+xml;base64,') or u=='about:blank' for u in REQUESTS) and not any(any(t in u for t in ['/approve','/reconcile','/sap/sync','/statements/upload','/statements/fetch','/statements/ocr']) for u in REQUESTS), sorted(set(REQUESTS)))
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server:
        server.terminate();server.wait(timeout=10);log.close()
    if created:
        cleaned = php("$u=App\\Models\\User::where('email','" + email + "')->first();if($u){Illuminate\\Support\\Facades\\DB::table('auth_events')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->delete();}echo json_encode(['cleaned'=>!App\\Models\\User::where('email','" + email + "')->exists()]);")['cleaned']
    result = {'scope':'UI-03 V3 only','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'synthetic_qa_cleaned':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','synthetic_qa_cleaned']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
