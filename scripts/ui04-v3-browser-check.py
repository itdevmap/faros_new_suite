"""UI-04-only browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/ui-04-v3/2026-11-16' / MODE
URL = 'http://127.0.0.1:8878'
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
    cdp.call('Page.getLayoutMetrics')
    cdp.js('document.fonts.ready.then(()=>new Promise(r=>setTimeout(r,120))).then(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))).then(()=>true)')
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
email = 'ui04-v3-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8878)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8878', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-ui04-chrome-'))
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
    stage = 'protected pages and AR baseline'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')
    snapshot('01-dashboard-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements'})
    wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && document.querySelector("[data-st-page-image]").complete && document.querySelector("[data-st-page-image]").naturalWidth>0')
    snapshot('02-statements-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/bank'})
    wait('!!document.querySelector("[data-bank-v3][data-ready=true]")')
    snapshot('03-bank-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/ar'})
    if MODE=='before':
        wait('!!document.querySelector(".empty-state") && document.readyState==="complete"')
        snapshot('04-ar-1672x941')
    else:
        wait('!!document.querySelector("[data-ar-v3][data-ready=true]")')
        snapshot('04-ar-1672x941')
        geometry=cdp.js("Object.fromEntries(['.ar-heading','.ar-kpis','.ar-tabs','.ar-workspace','.ar-invoices','.ar-payment','.ar-insights','.ar-payment-identity','.ar-evidence','.ar-allocation','.ar-allocation-summary','.ar-actions'].map(n=>{let r=document.querySelector(n).getBoundingClientRect();return[n,{x:r.x,y:r.y,width:r.width,height:r.height}]}))")
        (OUT/'geometry.json').write_text(json.dumps(geometry,indent=2),encoding='utf8')
        check('four_kpis_five_tabs_three_columns',cdp.js('document.querySelectorAll(".ar-kpis .v3-kpi").length===4&&document.querySelectorAll(".ar-tabs a").length===5&&getComputedStyle(document.querySelector(".ar-workspace")).gridTemplateColumns.split(" ").length===3'))
        check('default_actions_visible_at_reference_fold',cdp.js('document.documentElement.scrollHeight===941&&document.querySelector(".ar-actions").getBoundingClientRect().bottom<=document.querySelector(".ar-payment").getBoundingClientRect().bottom-8'))
        check('source_subset_kpis_and_unknown_actual_unapplied',cdp.js('document.querySelector(".ar-kpis").innerText.includes("Rp 152.000.000")&&document.querySelector(".ar-kpis").innerText.includes("Rp 25.000.000")&&document.querySelector(".ar-kpis").innerText.includes("Rp 95.000.000")&&document.querySelector(".ar-kpis").innerText.includes("Belum tersedia")&&!document.querySelector(".ar-kpis").innerText.includes("Rp 8.420.000.000")'))
        check('partial_allocation_55_of_75_and_ratio_not_confidence',cdp.js('document.querySelector("[data-ar-total]").innerText==="Rp 55.000.000"&&document.querySelector("[data-ar-remaining]").innerText==="Rp 20.000.000"&&document.querySelector("[data-ar-ratio]").innerText==="73,3%"&&document.querySelector(".ar-quality-box").innerText.includes("Bukan confidence engine")'))
        check('aging_all_subset_unknown_conflict_and_two_available_overdue_customers',cdp.js('document.querySelectorAll("[data-ar-aging-chart] .ar-aging-row").length===7&&document.querySelector(".ar-aging-row.unknown").innerText.includes("Rp 32.000.000")&&document.querySelectorAll("[data-ar-top-overdue] li").length===2'))
        check('business_actions_disabled',cdp.js('document.querySelectorAll(".ar-actions button[disabled]").length===2&&document.querySelector(".ar-invoices .v3-card-heading button").disabled'))
        click('[data-ar-add]')
        check('full_allocation_no_payment_double_count_or_status_change',cdp.js('document.querySelector("[data-ar-total]").innerText==="Rp 75.000.000"&&document.querySelector("[data-ar-remaining]").innerText==="Rp 0"&&document.querySelector("[data-ar-ratio]").innerText==="100%"&&document.querySelector("[data-ar-select=AR-001234]").innerText.includes("Open")'))
        click('[data-ar-document="AR-001234"]');check('evidence_link_truthful_unavailable',cdp.js('document.querySelector("[data-ar-feedback]").innerText.includes("Bukti SAP asli belum tersedia")'))
        click('[data-ar-save]');click('[data-ar-save]')
        check('idempotent_local_save_no_bank_scenario_collision',cdp.js('JSON.parse(sessionStorage.getItem("faros.ar.synthetic-scenario.v1")).status==="LOCAL_AR_SCENARIO_ONLY"&&sessionStorage.getItem("faros.premium.synthetic-scenario.v1")===null&&document.querySelector("[data-ar-feedback]").innerText.includes("tidak digandakan")&&document.querySelector(".ar-local-history summary").innerText.includes("(1)")'))
        for invalid,expected in [('', 'kosong bukan nol'),('-1','rupiah bulat'),('0.5','rupiah bulat'),('1e3','rupiah bulat'),('25000001','melebihi outstanding'),('9007199254740992','aritmetika aman')]:
            value('[data-ar-amount="AR-001234"]',invalid,'input')
            check('allocation_reject_'+(invalid or 'blank'),cdp.js('document.querySelector("[data-ar-save]").disabled&&document.querySelector("[data-ar-allocation-error]").innerText.includes('+json.dumps(expected)+')&&document.querySelector("[data-ar-total]").innerText==="Tidak valid"'))
        snapshot('05-invalid-allocation')
        value('[data-ar-amount="AR-001234"]','25000000','input')
        value('[data-ar-cutoff]','2026-10-03')
        check('after_cutoff_invoice_excluded_from_list_and_cannot_remain_allocated',cdp.js('document.querySelectorAll("[data-ar-select]").length===2&&document.querySelector("[data-ar-save]").disabled&&document.querySelector("[data-ar-allocation-error]").innerText.includes("di luar cut-off")&&document.querySelector("[data-ar-kpi=total]").innerText.includes("Rp 55.000.000")'))
        snapshot('06-cutoff-allocation-error')
        value('[data-ar-cutoff]','2026-10-02')
        check('before_payment_cutoff_clears_stale_payment_and_candidates',cdp.js('document.querySelectorAll("[data-ar-select]").length===0&&document.querySelectorAll("[data-ar-amount]").length===0&&document.querySelector("[data-ar-ratio]").innerText==="\u2014"'))
        value('[data-ar-cutoff]','2026-11-17')
        check('future_cutoff_rejected_not_zero',cdp.js('document.querySelector("[data-ar-feedback]").classList.contains("error")&&document.querySelector("[data-ar-kpi=total]").innerText.includes("Belum tersedia")&&document.querySelectorAll("[data-ar-amount]").length===0'))
        value('[data-ar-cutoff]','')
        check('missing_cutoff_explicit_error',cdp.js('document.querySelector("[data-ar-feedback]").innerText.includes("Cut-off wajib valid")'))
        value('[data-ar-cutoff]','2026-11-16')
        click('[data-ar-remove="AR-001236"]')
        check('remove_restores_partial_remaining',cdp.js('document.querySelector("[data-ar-total]").innerText==="Rp 55.000.000"&&document.querySelector("[data-ar-remaining]").innerText==="Rp 20.000.000"'))
        cdp.js('window.originalSetItem=Storage.prototype.setItem;Storage.prototype.setItem=function(){throw new Error("QA storage denied")};true');click('[data-ar-save]')
        check('storage_error_no_false_success',cdp.js('document.querySelector("[data-ar-feedback]").classList.contains("error")&&document.querySelector("[data-ar-feedback]").innerText.includes("gagal disimpan")&&!document.querySelector("[data-ar-save]").disabled&&document.querySelector(".ar-local-history summary").innerText.includes("(1)")'))
        cdp.js('Storage.prototype.setItem=originalSetItem;window.arChecks=null;import("/js/ar-v3.js").then(m=>{const d=JSON.parse(document.querySelector("#ar-preview-data").textContent),p=d.payments[0],cut=d.as_of;let out={duplicate:m.validateArScenario(d,p,[["AR-001234","1"],["AR-001234","1"]],cut).error,foreignCustomer:m.validateArScenario(d,p,[["AR-001237","1"]],cut).error,overPayment:m.validateArScenario(d,{...p,amount:50000000},[["AR-001234","25000000"],["AR-001235","30000000"]],cut).error,zero:m.validateArScenario(d,p,[["AR-001234","0"]],cut).total,conflict:m.validateArScenario(d,{...p,partner:d.invoices[4].partner},[["AR-001238","1"]],cut).error,paymentAfterCutoff:m.validateArScenario(d,p,[],"2026-10-02").error,invalidDate:m.portfolio(d,"2026-02-30")};for(const key of ["company","source","environment","company_db","currency"]){let clone=structuredClone(d);clone.invoices[0][key]="FOREIGN";out[key]=m.validateArScenario(clone,p,[["AR-001234","1"]],cut).error;}out.paymentScope=m.validateArScenario(d,{...p,company:"FOREIGN"},[],cut).error;out.ageBoundaries=[0,1,30,31,60,61,90,91,120,121].map(days=>{let date=new Date(cut+"T00:00:00Z");date.setUTCDate(date.getUTCDate()-days);return m.agingFor({due_on:date.toISOString().slice(0,10),conflict:false},cut)});window.arChecks=out;});true')
        wait('window.arChecks!==null')
        check('presentation_guards_duplicate_wrong_customer_overpayment_conflict_zero',cdp.js('arChecks.duplicate.includes("dua kali")&&arChecks.foreignCustomer.includes("berbeda customer")&&arChecks.overPayment.includes("melebihi nominal payment")&&arChecks.zero===0&&arChecks.conflict.includes("konflik/Settled")'))
        check('presentation_guards_company_source_environment_companydb_currency',cdp.js('["company","source","environment","company_db","currency"].every(k=>arChecks[k].includes("berbeda customer"))&&arChecks.paymentScope.includes("di luar company")'))
        check('presentation_cutoff_payment_and_invalid_calendar_date_guards',cdp.js('arChecks.paymentAfterCutoff.includes("Payment belum tersedia")&&arChecks.invalidDate===null'))
        check('aging_exact_day_boundaries',cdp.js('JSON.stringify(arChecks.ageBoundaries)===JSON.stringify(["current","1\u201330","1\u201330","31\u201360","31\u201360","61\u201390","61\u201390","91\u2013120","91\u2013120",">120"])'))
        click('[data-ar-select="AR-001237"]')
        check('wrong_customer_does_not_reuse_abc_payment',cdp.js('document.querySelectorAll("[data-ar-amount]").length===0&&document.querySelector("[data-ar-payment-detail]").innerText.includes("PT DEF Makmur")&&!document.querySelector("[data-ar-payment-detail]").innerText.includes("IP-000458")&&document.querySelector("[data-ar-ratio]").innerText==="\u2014"'))
        snapshot('07-other-customer-no-payment')
        click('[data-ar-select="AR-001238"]')
        check('settled_positive_outstanding_conflict_retained',cdp.js('document.querySelector("[data-ar-payment-detail]").innerText.includes("Konflik data sumber")&&document.querySelector("[data-ar-payment-detail]").innerText.includes("Rp 32.000.000")&&document.querySelectorAll("[data-ar-amount]").length===0&&document.querySelector("[data-ar-select=AR-001238]").innerText.includes("Settled")'))
        snapshot('08-source-conflict')
        value('[data-ar-query]','nothing-local-found','input');check('local_search_busy',cdp.js('document.querySelector("[data-ar-invoice-list]").getAttribute("aria-busy")==="true"'))
        wait('!document.querySelector("[data-ar-empty]").hidden')
        check('empty_clears_detail_and_retains_focus',cdp.js('document.querySelectorAll("[data-ar-select]").length===0&&document.querySelectorAll("[data-ar-amount]").length===0&&document.activeElement.matches("[data-ar-query]")'))
        snapshot('09-empty-search');click('[data-ar-reset]')
        click('[data-ar-filter-toggle]');value('[data-ar-customer]','PT ABC Sejahtera');value('[data-ar-status]','Open');value('[data-ar-aging]','overdue')
        check('combined_customer_status_aging_filters_and_chips',cdp.js('document.querySelectorAll("[data-ar-select]").length===2&&document.querySelector("[data-ar-customer-caption]").innerText.includes("PT ABC")&&document.querySelector("[data-ar-status-caption]").innerText.includes("Open")'))
        cdp.js('document.querySelector("[data-ar-filters]").reset();true');value('[data-ar-page-size]','3');click('[data-ar-next]')
        check('local_paging_selection_matches_visible_page',cdp.js('document.querySelectorAll("[data-ar-select]").length===2&&document.querySelector("[data-ar-page]").innerText==="2"&&document.querySelector("[data-ar-select][aria-pressed=true]").dataset.arSelect==="AR-001237"'))
        cdp.js('document.querySelector("[data-ar-filters]").reset();window.ui04Sentinel="same-document";true')
        stage='five tabs'
        click('[data-ar-tab="Incoming Payment"]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!!document.querySelector("[data-ar-payment-list]")&&!document.querySelector(".premium-shell-loading")')
        click('[data-ar-select-payment="IP-000458"]')
        check('incoming_payment_context_partial_navigation',cdp.js('window.ui04Sentinel==="same-document"&&document.querySelectorAll("[data-ar-select-payment]").length===1&&document.querySelector("[data-ar-payment-detail]").innerText.includes("PT ABC Sejahtera")'))
        snapshot('10-incoming-payment')
        click('[data-ar-tab="Credit Memo"]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!!document.querySelector(".ar-secondary")&&!document.querySelector(".premium-shell-loading")')
        check('credit_memo_unknown_not_zero_or_created',cdp.js('document.querySelector(".ar-secondary").innerText.includes("bukan saldo nol")&&document.querySelector(".ar-secondary button").disabled&&document.querySelectorAll("[data-ar-amount]").length===0'))
        snapshot('11-credit-memo-unavailable')
        click('[data-ar-tab="Alokasi"]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!!document.querySelector("[data-ar-total]")&&!document.querySelector(".premium-shell-loading")')
        check('allocation_tab_same_scoped_scenario',cdp.js('document.querySelector("[data-ar-total]").innerText==="Rp 55.000.000"&&document.querySelectorAll(".ar-actions button[disabled]").length===2'))
        click('[data-ar-tab="Aging & AR-to-GL"]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!!document.querySelector(".ar-gl")&&!document.querySelector(".premium-shell-loading")')
        check('ar_to_gl_unknown_no_fake_difference_or_approved_export',cdp.js('document.querySelectorAll(".ar-gl dd").length===4&&[...document.querySelectorAll(".ar-gl dd")].every(e=>e.innerText==="Belum tersedia")&&document.querySelector(".ar-gl button").disabled'))
        snapshot('12-aging-gl-unavailable')
        click('[data-ar-tab="Invoice"]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!!document.querySelector("[data-ar-invoice-list]")&&!document.querySelector(".premium-shell-loading")')
        stage='shared partial navigation and async'
        for module,ready in [('bank','bank'),('statements','statements')]:
            click('.v3-nav[href$="/workspace/'+module+'"]');wait('!!document.querySelector("[data-'+ready+'-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
            check('partial_ar_'+module,cdp.js('window.ui04Sentinel==="same-document"'))
        click('.v3-nav[href$="/dashboard"]');wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('partial_to_dashboard',cdp.js('window.ui04Sentinel==="same-document"'))
        click('.v3-nav[href$="/workspace/ar"]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        cdp.js('window.originalFetch=fetch;window.fetchCount=0;window.fetch=(...a)=>{fetchCount++;return new Promise(r=>window.releaseFetch=()=>r(originalFetch(...a)))};true');click('.v3-refresh')
        check('actual_get_loading_disables_refresh',cdp.js('document.querySelector("#premium-shell").getAttribute("aria-busy")==="true"&&document.querySelector(".v3-refresh").disabled&&!document.querySelector("[data-request-status]").hidden'))
        click('.v3-refresh');check('single_flight_refresh',cdp.js('fetchCount===1'));cdp.js('releaseFetch();true');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');cdp.js('window.fetch=originalFetch;true')
        check('refresh_success_not_sap_sync',cdp.js('document.querySelector("[data-preview-toast]").innerText.includes("Tidak ada sinkronisasi SAP")'));click('[data-dismiss-toast]')
        cdp.js('window.fetch=()=>Promise.reject(new Error("QA request denied"));true');click('.v3-refresh');wait('!!document.querySelector("[data-retry-preview]")&&!document.querySelector(".premium-shell-loading")')
        check('failed_get_keeps_previous_data',cdp.js('document.querySelectorAll("[data-ar-select]").length===5&&document.querySelector("[data-request-status]").classList.contains("error")&&!document.querySelector(".v3-refresh").disabled'))
        snapshot('13-request-error');cdp.js('window.fetch=originalFetch;true');click('[data-retry-preview]');wait('!!document.querySelector("[data-ar-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('retry_recovers',True);click('[data-dismiss-toast]')
        stage='responsive shell'
        click('[data-v3-sidebar-toggle]');check('desktop_sidebar_collapses',cdp.js('document.querySelector("#v3-sidebar").getBoundingClientRect().width===78'));click('[data-v3-sidebar-toggle]')
        click('[data-v3-profile-toggle]');check('actual_profile_available',cdp.js('!document.querySelector("#v3-profile-menu").hidden&&document.querySelector("#v3-profile-menu").innerText.includes("UI Reviewer")'));click('[data-v3-profile-toggle]')
        click('[data-ar-guide]');check('inline_guide_works',cdp.js('!document.querySelector("[data-ar-guide-text]").hidden'));click('[data-ar-guide]')
        for width,height,mobile in [(1600,900,False),(1440,900,False),(1024,900,False),(390,844,True)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':mobile})
            cdp.js('window.ui04BeforeResizeNavigation=true;true')
            cdp.call('Page.navigate',{'url':URL+'/workspace/ar'})
            wait('window.ui04BeforeResizeNavigation!==true&&!!document.querySelector("[data-ar-v3][data-ready=true]")&&document.readyState==="complete"')
            snapshot('14-ar-'+str(width),full=True);check('exact_viewport_'+str(width),cdp.js('innerWidth')==width)
            if width>=1251:check('desktop_actions_remain_visible_'+str(width),cdp.js('document.querySelector(".ar-actions").getBoundingClientRect().bottom<=document.querySelector(".ar-payment").getBoundingClientRect().bottom-1&&document.querySelector(".ar-allocation-summary").getBoundingClientRect().bottom<=document.querySelector(".ar-actions").getBoundingClientRect().top'))
        check('hidden_mobile_navigation_inert',cdp.js('document.querySelector("#v3-sidebar").inert'));click('[data-v3-sidebar-toggle]');check('mobile_drawer_opens',cdp.js('!document.querySelector("#v3-sidebar").inert'));click('[data-v3-sidebar-scrim]');check('mobile_drawer_closes',cdp.js('document.querySelector("#v3-sidebar").inert'))
        cdp.call('Page.navigate',{'url':URL+'/workspace/ap'});wait('!!document.querySelector(".empty-state")&&document.readyState==="complete"');check('UI05_and_later_not_implemented',cdp.js('!document.querySelector("#premium-shell")&&!document.querySelector("[data-ar-v3]")'))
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
    result = {'scope':'UI-04 V3 only','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'synthetic_qa_cleaned':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','synthetic_qa_cleaned']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
