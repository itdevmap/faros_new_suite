"""UI-05-only browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/ui-05-v3/2026-11-16' / MODE
URL = 'http://127.0.0.1:8879'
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
email = 'ui05-v3-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8879)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8879', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-ui05-chrome-'))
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
    stage = 'protected pages and AP baseline'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')
    snapshot('01-dashboard-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements'})
    wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && document.querySelector("[data-st-page-image]").complete && document.querySelector("[data-st-page-image]").naturalWidth>0')
    snapshot('02-statements-preserved-1672x941')
    for module,index in [('bank','03'),('ar','04')]:
        cdp.call('Page.navigate',{'url':URL+'/workspace/'+module})
        wait('!!document.querySelector("[data-'+module+'-v3][data-ready=true]")')
        snapshot(index+'-'+module+'-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/ap'})
    if MODE=='before':
        wait('!!document.querySelector(".empty-state") && document.readyState==="complete"')
        snapshot('05-ap-1672x941')
    else:
        wait('!!document.querySelector("[data-ap-v3][data-ready=true]")')
        snapshot('05-ap-1672x941')
        geometry=cdp.js("Object.fromEntries(['.ap-heading','.ap-kpis','.ap-tabs','.ap-workspace','.ap-invoices','.ap-payment','.ap-insights','.ap-payment-identity','.ap-evidence','.ap-allocation','.ap-allocation-summary','.ap-actions'].map(n=>{let r=document.querySelector(n).getBoundingClientRect();return[n,{x:r.x,y:r.y,width:r.width,height:r.height}]}))")
        (OUT/'geometry.json').write_text(json.dumps(geometry,indent=2),encoding='utf8')
        check('four_kpis_five_tabs_three_columns',cdp.js('document.querySelectorAll(".ap-kpis .v3-kpi").length===4&&document.querySelectorAll(".ap-tabs a").length===5&&getComputedStyle(document.querySelector(".ap-workspace")).gridTemplateColumns.split(" ").length===3'))
        check('default_actions_visible_at_reference_fold',cdp.js('document.documentElement.scrollHeight===941&&document.querySelector(".ap-actions").getBoundingClientRect().bottom<=document.querySelector(".ap-payment").getBoundingClientRect().bottom-8'))
        check('source_subset_kpis_and_unknown_actual_unapplied',cdp.js('document.querySelector(".ap-kpis").innerText.includes("Rp 163.000.000")&&document.querySelector(".ap-kpis").innerText.includes("Rp 85.000.000")&&document.querySelector(".ap-kpis").innerText.includes("Rp 53.000.000")&&document.querySelector(".ap-kpis").innerText.includes("Belum tersedia")&&!document.querySelector(".ap-kpis").innerText.includes("Rp 8.420.000.000")'))
        check('full_120m_allocation_and_ratio_not_paid',cdp.js('document.querySelector("[data-ap-total]").innerText==="Rp 120.000.000"&&document.querySelector("[data-ap-remaining]").innerText==="Rp 0"&&document.querySelector("[data-ap-ratio]").innerText==="100%"&&document.querySelector(".ap-quality-box").innerText.includes("bukan bukti AP Paid")'))
        check('due_soon_85m_two_bills_discount_and_duplicate_unknown',cdp.js('document.querySelector("[data-ap-due-count]").innerText==="2 tagihan contoh"&&document.querySelector("[data-ap-due-amount]").innerText==="Rp 85.000.000"&&document.querySelector(".ap-discount").innerText.includes("Belum tersedia")&&document.querySelector(".ap-risk").innerText.includes("Duplikasi belum diperiksa")&&document.querySelector(".ap-risk").innerText.includes("clearing belum diverifikasi")'))
        check('business_actions_disabled',cdp.js('document.querySelectorAll(".ap-actions button[disabled]").length===2&&document.querySelector(".ap-invoices .v3-card-heading button").disabled'))
        click('[data-ap-remove="AP-002103"]')
        check('partial_75m_allocation_no_payment_double_count_or_status_change',cdp.js('document.querySelector("[data-ap-total]").innerText==="Rp 75.000.000"&&document.querySelector("[data-ap-remaining]").innerText==="Rp 45.000.000"&&document.querySelector("[data-ap-ratio]").innerText==="62,5%"&&document.querySelector("[data-ap-select=AP-002101]").innerText.includes("Open")'))
        click('[data-ap-document="AP-002101"]');check('evidence_link_truthful_unavailable',cdp.js('document.querySelector("[data-ap-feedback]").innerText.includes("Bukti SAP asli belum tersedia")'))
        click('[data-ap-save]');click('[data-ap-save]')
        check('idempotent_local_save_no_bank_scenario_collision',cdp.js('JSON.parse(sessionStorage.getItem("faros.ap.synthetic-scenario.v1")).status==="LOCAL_AP_SCENARIO_ONLY"&&sessionStorage.getItem("faros.premium.synthetic-scenario.v1")===null&&document.querySelector("[data-ap-feedback]").innerText.includes("tidak digandakan")&&document.querySelector(".ap-local-history summary").innerText.includes("(1)")'))
        for invalid,expected in [('', 'kosong bukan nol'),('-1','rupiah bulat'),('0.5','rupiah bulat'),('1e3','rupiah bulat'),('40000001','melebihi outstanding'),('9007199254740992','aritmetika aman')]:
            value('[data-ap-amount="AP-002101"]',invalid,'input')
            check('allocation_reject_'+(invalid or 'blank'),cdp.js('document.querySelector("[data-ap-save]").disabled&&document.querySelector("[data-ap-allocation-error]").innerText.includes('+json.dumps(expected)+')&&document.querySelector("[data-ap-total]").innerText==="Tidak valid"'))
        snapshot('06-invalid-allocation')
        value('[data-ap-amount="AP-002101"]','40000000','input')
        click('[data-ap-add]')
        value('[data-ap-cutoff]','2026-10-05')
        check('after_cutoff_invoice_excluded_from_list_and_cannot_remain_allocated',cdp.js('document.querySelectorAll("[data-ap-select]").length===2&&document.querySelector("[data-ap-save]").disabled&&document.querySelector("[data-ap-allocation-error]").innerText.includes("di luar cut-off")&&document.querySelector("[data-ap-kpi=total]").innerText.includes("Rp 75.000.000")'))
        snapshot('07-cutoff-allocation-error')
        value('[data-ap-cutoff]','2026-10-03')
        check('before_payment_cutoff_clears_stale_payment_and_candidates',cdp.js('document.querySelectorAll("[data-ap-select]").length===0&&document.querySelectorAll("[data-ap-amount]").length===0&&document.querySelector("[data-ap-ratio]").innerText==="\u2014"'))
        value('[data-ap-cutoff]','2026-11-17')
        check('future_cutoff_rejected_not_zero',cdp.js('document.querySelector("[data-ap-feedback]").classList.contains("error")&&document.querySelector("[data-ap-kpi=total]").innerText.includes("Belum tersedia")&&document.querySelectorAll("[data-ap-amount]").length===0'))
        value('[data-ap-cutoff]','')
        check('missing_cutoff_explicit_error',cdp.js('document.querySelector("[data-ap-feedback]").innerText.includes("Cut-off wajib valid")'))
        value('[data-ap-cutoff]','2026-11-16')
        click('[data-ap-remove="AP-002103"]')
        check('remove_restores_partial_remaining',cdp.js('document.querySelector("[data-ap-total]").innerText==="Rp 75.000.000"&&document.querySelector("[data-ap-remaining]").innerText==="Rp 45.000.000"'))
        value('[data-ap-amount="AP-002101"]','35000000','input')
        cdp.js('window.originalSetItem=Storage.prototype.setItem;Storage.prototype.setItem=function(){throw new Error("QA storage denied")};true');click('[data-ap-save]')
        check('storage_error_no_false_success',cdp.js('document.querySelector("[data-ap-feedback]").classList.contains("error")&&document.querySelector("[data-ap-feedback]").innerText.includes("gagal disimpan")&&!document.querySelector("[data-ap-save]").disabled&&document.querySelector(".ap-local-history summary").innerText.includes("(1)")'))
        cdp.js('Storage.prototype.setItem=originalSetItem;window.apChecks=null;import("/js/ap-v3.js").then(m=>{const d=JSON.parse(document.querySelector("#ap-preview-data").textContent),p=d.payments[0],cut=d.as_of;let out={duplicate:m.validateApScenario(d,p,[["AP-002101","1"],["AP-002101","1"]],cut).error,foreignVendor:m.validateApScenario(d,p,[["AP-002104","1"]],cut).error,overPayment:m.validateApScenario(d,{...p,amount:50000000},[["AP-002101","40000000"],["AP-002102","35000000"]],cut).error,zero:m.validateApScenario(d,p,[["AP-002101","0"]],cut).total,conflict:m.validateApScenario(d,{...p,partner:d.invoices[4].partner},[["AP-002105","1"]],cut).error,paymentAfterCutoff:m.validateApScenario(d,p,[],"2026-10-03").error,invalidDate:m.portfolio(d,"2026-02-30")};for(const key of ["company","source","environment","company_db","currency"]){let clone=structuredClone(d);clone.invoices[0][key]="FOREIGN";out[key]=m.validateApScenario(clone,p,[["AP-002101","1"]],cut).error;}out.paymentScope=m.validateApScenario(d,{...p,company:"FOREIGN"},[],cut).error;out.ageBoundaries=[0,1,30,31,60,61,90,91,120,121].map(days=>{let date=new Date(cut+"T00:00:00Z");date.setUTCDate(date.getUTCDate()-days);return m.agingFor({due_on:date.toISOString().slice(0,10),conflict:false},cut)});window.apChecks=out;});true')
        wait('window.apChecks!==null')
        check('presentation_guards_duplicate_wrong_vendor_overpayment_conflict_zero',cdp.js('apChecks.duplicate.includes("dua kali")&&apChecks.foreignVendor.includes("berbeda vendor")&&apChecks.overPayment.includes("melebihi nominal payment")&&apChecks.zero===0&&apChecks.conflict.includes("konflik/Settled")'))
        check('presentation_guards_company_source_environment_companydb_currency',cdp.js('["company","source","environment","company_db","currency"].every(k=>apChecks[k].includes("berbeda vendor"))&&apChecks.paymentScope.includes("di luar company")'))
        check('presentation_cutoff_payment_and_invalid_calendar_date_guards',cdp.js('apChecks.paymentAfterCutoff.includes("Payment belum tersedia")&&apChecks.invalidDate===null'))
        check('aging_exact_day_boundaries',cdp.js('JSON.stringify(apChecks.ageBoundaries)===JSON.stringify(["current","1\u201330","1\u201330","31\u201360","31\u201360","61\u201390","61\u201390","91\u2013120","91\u2013120",">120"])'))
        value('[data-ap-amount="AP-002101"]','40000000','input')
        click('[data-ap-reset-allocation]');check('refill_example_not_engine',cdp.js('document.querySelector("[data-ap-total]").innerText==="Rp 120.000.000"&&document.querySelector("[data-ap-feedback]").innerText.includes("Tidak menjalankan matching engine")'))
        click('[data-ap-remove="AP-002103"]')
        click('[data-ap-select="AP-002104"]')
        check('wrong_vendor_does_not_reuse_xyz_payment',cdp.js('document.querySelectorAll("[data-ap-amount]").length===0&&document.querySelector("[data-ap-payment-detail]").innerText.includes("PT Vendor Karya")&&!document.querySelector("[data-ap-payment-detail]").innerText.includes("OP-000789")&&document.querySelector("[data-ap-ratio]").innerText==="\u2014"'))
        snapshot('08-other-vendor-no-payment')
        click('[data-ap-select="AP-002105"]')
        check('settled_positive_outstanding_conflict_retained',cdp.js('document.querySelector("[data-ap-payment-detail]").innerText.includes("Konflik data sumber")&&document.querySelector("[data-ap-payment-detail]").innerText.includes("Rp 25.000.000")&&document.querySelectorAll("[data-ap-amount]").length===0&&document.querySelector("[data-ap-select=AP-002105]").innerText.includes("Settled")'))
        snapshot('09-source-conflict')
        value('[data-ap-query]','nothing-local-found','input');check('local_search_busy',cdp.js('document.querySelector("[data-ap-invoice-list]").getAttribute("aria-busy")==="true"'))
        wait('!document.querySelector("[data-ap-empty]").hidden')
        check('empty_clears_detail_and_retains_focus',cdp.js('document.querySelectorAll("[data-ap-select]").length===0&&document.querySelectorAll("[data-ap-amount]").length===0&&document.activeElement.matches("[data-ap-query]")'))
        snapshot('10-empty-search');click('[data-ap-reset]')
        click('[data-ap-filter-toggle]');value('[data-ap-vendor]','PT Supplier XYZ');value('[data-ap-status]','Open');value('[data-ap-aging]','overdue')
        check('combined_vendor_status_aging_filters_and_chips',cdp.js('document.querySelectorAll("[data-ap-select]").length===1&&document.querySelector("[data-ap-vendor-caption]").innerText.includes("PT Supplier")&&document.querySelector("[data-ap-status-caption]").innerText.includes("Open")'))
        cdp.js('document.querySelector("[data-ap-filters]").reset();true');value('[data-ap-page-size]','3');click('[data-ap-next]')
        check('local_paging_selection_matches_visible_page',cdp.js('document.querySelectorAll("[data-ap-select]").length===2&&document.querySelector("[data-ap-page]").innerText==="2"&&document.querySelector("[data-ap-select][aria-pressed=true]").dataset.apSelect==="AP-002104"'))
        cdp.js('document.querySelector("[data-ap-filters]").reset();window.ui05Sentinel="same-document";true')
        click('[data-ap-show-due-soon]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        check('due_soon_drilldown_uses_existing_route_and_dates',cdp.js('document.querySelectorAll("[data-ap-select]").length===2&&!!document.querySelector("[data-ap-select=AP-002101]")&&!!document.querySelector("[data-ap-select=AP-002103]")&&document.querySelector("[data-ap-aging]").value==="due-soon"&&window.ui05Sentinel==="same-document"'))
        snapshot('12-due-soon-filter')
        click('[data-ap-tab="Tagihan"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        stage='five tabs'
        click('[data-ap-tab="Outgoing Payment"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!!document.querySelector("[data-ap-payment-list]")&&!document.querySelector(".premium-shell-loading")')
        click('[data-ap-select-payment="OP-000789"]')
        check('outgoing_payment_context_partial_navigation',cdp.js('window.ui05Sentinel==="same-document"&&document.querySelectorAll("[data-ap-select-payment]").length===1&&document.querySelector("[data-ap-payment-detail]").innerText.includes("PT Supplier XYZ")'))
        snapshot('11-outgoing-payment')
        click('[data-ap-tab="Credit Memo"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!!document.querySelector(".ap-secondary")&&!document.querySelector(".premium-shell-loading")')
        check('credit_memo_unknown_not_zero_or_created',cdp.js('document.querySelector(".ap-secondary").innerText.includes("bukan saldo nol")&&document.querySelector(".ap-secondary button").disabled&&document.querySelectorAll("[data-ap-amount]").length===0'))
        snapshot('12-credit-memo-unavailable')
        click('[data-ap-tab="Alokasi"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!!document.querySelector("[data-ap-total]")&&!document.querySelector(".premium-shell-loading")')
        check('allocation_tab_same_scoped_scenario',cdp.js('document.querySelector("[data-ap-total]").innerText==="Rp 75.000.000"&&document.querySelectorAll(".ap-actions button[disabled]").length===2'))
        click('[data-ap-tab="Aging & AP-to-GL"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!!document.querySelector(".ap-gl")&&!document.querySelector(".premium-shell-loading")')
        check('ap_to_gl_unknown_no_fake_difference_or_approved_export',cdp.js('document.querySelectorAll(".ap-gl dd").length===4&&[...document.querySelectorAll(".ap-gl dd")].every(e=>e.innerText==="Belum tersedia")&&document.querySelector(".ap-gl button").disabled'))
        snapshot('13-aging-gl-unavailable')
        click('[data-ap-tab="Tagihan"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!!document.querySelector("[data-ap-invoice-list]")&&!document.querySelector(".premium-shell-loading")')
        stage='shared partial navigation and async'
        for module,ready in [('bank','bank'),('statements','statements'),('ar','ar')]:
            click('.v3-nav[href$="/workspace/'+module+'"]');wait('!!document.querySelector("[data-'+ready+'-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
            check('partial_ap_'+module,cdp.js('window.ui05Sentinel==="same-document"'))
        click('.v3-nav[href$="/dashboard"]');wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('partial_to_dashboard',cdp.js('window.ui05Sentinel==="same-document"'))
        click('.v3-nav[href$="/workspace/ap"]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        cdp.js('window.originalFetch=fetch;window.fetchCount=0;window.fetch=(...a)=>{fetchCount++;return new Promise(r=>window.releaseFetch=()=>r(originalFetch(...a)))};true');click('.v3-refresh')
        check('actual_get_loading_disables_refresh',cdp.js('document.querySelector("#premium-shell").getAttribute("aria-busy")==="true"&&document.querySelector(".v3-refresh").disabled&&!document.querySelector("[data-request-status]").hidden'))
        click('.v3-refresh');check('single_flight_refresh',cdp.js('fetchCount===1'));cdp.js('releaseFetch();true');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');cdp.js('window.fetch=originalFetch;true')
        check('refresh_success_not_sap_sync',cdp.js('document.querySelector("[data-preview-toast]").innerText.includes("Tidak ada sinkronisasi SAP")'));click('[data-dismiss-toast]')
        cdp.js('window.fetch=()=>Promise.reject(new Error("QA request denied"));true');click('.v3-refresh');wait('!!document.querySelector("[data-retry-preview]")&&!document.querySelector(".premium-shell-loading")')
        check('failed_get_keeps_previous_data',cdp.js('document.querySelectorAll("[data-ap-select]").length===5&&document.querySelector("[data-request-status]").classList.contains("error")&&!document.querySelector(".v3-refresh").disabled'))
        snapshot('14-request-error');cdp.js('window.fetch=originalFetch;true');click('[data-retry-preview]');wait('!!document.querySelector("[data-ap-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('retry_recovers',True);click('[data-dismiss-toast]')
        stage='responsive shell'
        click('[data-v3-sidebar-toggle]');check('desktop_sidebar_collapses',cdp.js('document.querySelector("#v3-sidebar").getBoundingClientRect().width===78'));click('[data-v3-sidebar-toggle]')
        click('[data-v3-profile-toggle]');check('actual_profile_available',cdp.js('!document.querySelector("#v3-profile-menu").hidden&&document.querySelector("#v3-profile-menu").innerText.includes("UI Reviewer")'));click('[data-v3-profile-toggle]')
        click('[data-ap-guide]');check('inline_guide_works',cdp.js('!document.querySelector("[data-ap-guide-text]").hidden'));click('[data-ap-guide]')
        for width,height,mobile in [(1600,900,False),(1440,900,False),(1024,900,False),(390,844,True)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':mobile})
            cdp.js('window.ui05BeforeResizeNavigation=true;true')
            cdp.call('Page.navigate',{'url':URL+'/workspace/ap'})
            wait('window.ui05BeforeResizeNavigation!==true&&!!document.querySelector("[data-ap-v3][data-ready=true]")&&document.readyState==="complete"')
            snapshot('15-ap-'+str(width),full=True);check('exact_viewport_'+str(width),cdp.js('innerWidth')==width)
            if width>=1251:check('desktop_actions_remain_visible_'+str(width),cdp.js('document.querySelector(".ap-actions").getBoundingClientRect().bottom<=document.querySelector(".ap-payment").getBoundingClientRect().bottom-1&&document.querySelector(".ap-allocation-summary").getBoundingClientRect().bottom<=document.querySelector(".ap-actions").getBoundingClientRect().top'))
        check('hidden_mobile_navigation_inert',cdp.js('document.querySelector("#v3-sidebar").inert'));click('[data-v3-sidebar-toggle]');check('mobile_drawer_opens',cdp.js('!document.querySelector("#v3-sidebar").inert'));click('[data-v3-sidebar-scrim]');check('mobile_drawer_closes',cdp.js('document.querySelector("#v3-sidebar").inert'))
        cdp.call('Page.navigate',{'url':URL+'/workspace/working-capital'});wait('!!document.querySelector(".empty-state")&&document.readyState==="complete"');check('UI06_and_later_not_implemented',cdp.js('!document.querySelector("#premium-shell")&&!document.querySelector("[data-ap-v3]")'))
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
    result = {'scope':'UI-05 V3 only','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'synthetic_qa_cleaned':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','synthetic_qa_cleaned']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
