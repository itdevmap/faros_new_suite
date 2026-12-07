"""UI-06-only browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/ui-06-v3/2026-11-16' / MODE
URL = 'http://127.0.0.1:8880'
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
    cdp.call('Page.bringToFront')
    # A discarded first capture flushes the headless compositor; it changes no app state.
    cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': full})
    cdp.js('new Promise(r=>setTimeout(r,150)).then(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))).then(()=>true)')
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
email = 'ui06-v3-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8880)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8880', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-ui06-chrome-'))
    browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('Chrome debugging port was not ready.')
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
    stage = 'protected pages and WC baseline'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')
    snapshot('01-dashboard-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements'})
    wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && document.querySelector("[data-st-page-image]").complete && document.querySelector("[data-st-page-image]").naturalWidth>0')
    snapshot('02-statements-preserved-1672x941')
    for module,index in [('bank','03'),('ar','04'),('ap','05')]:
        cdp.call('Page.navigate',{'url':URL+'/workspace/'+module})
        wait('!!document.querySelector("[data-'+module+'-v3][data-ready=true]")')
        snapshot(index+'-'+module+'-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/working-capital'})
    if MODE=='before':
        wait('!!document.querySelector(".empty-state") && document.readyState==="complete"')
        snapshot('06-working-capital-1672x941')
    else:
        wait('!!document.querySelector("[data-wc-v3][data-ready=true]")')
        snapshot('06-working-capital-1672x941')
        if MODE=='after':
            geometry=cdp.js('Object.fromEntries([".wc-heading",".wc-kpis",".wc-tabs",".wc-context",".wc-overview",".wc-week-card",".wc-chart-card",".wc-account-card",".wc-funding-card",".wc-insights"].map(n=>{let r=document.querySelector(n).getBoundingClientRect();return[n,{x:r.x,y:r.y,width:r.width,height:r.height}]}))')
            (OUT/'geometry.json').write_text(json.dumps(geometry,indent=2),encoding='utf8')
            check('four_kpis_nine_tabs_main_and_insight_columns',cdp.js('document.querySelectorAll(".wc-kpis .v3-kpi").length===4&&document.querySelectorAll(".wc-tabs a").length===9&&getComputedStyle(document.querySelector(".wc-overview")).gridTemplateColumns.split(" ").length===2'))
            check('five_complete_week_rows_visible_at_fold',cdp.js('document.querySelectorAll("[data-wc-week-row]").length===5&&document.querySelector("[data-wc-week-row=\\"2026-W50\\"]").getBoundingClientRect().bottom<=document.querySelector(".wc-week-card").getBoundingClientRect().bottom-7'))
            check('default_w47_kpis_source_balance_budget_and_forecast',cdp.js('document.querySelector(".wc-kpis").innerText.includes("Rp 8.450.000.000")&&document.querySelector(".wc-kpis").innerText.includes("Rp 1.200.000.000")&&document.querySelector(".wc-kpis").innerText.includes("Rp 1.600.000.000")&&document.querySelector(".wc-kpis").innerText.includes("Rp 8.050.000.000")'))
            check('future_actual_unknown_coverage_one_of_five',cdp.js('document.querySelector("[data-wc-coverage-ratio]").innerText==="20%"&&document.querySelector("[data-wc-insight=actual_ar]").innerText==="Belum tersedia"&&document.querySelector("[data-wc-insight=actual_ap]").innerText==="Belum tersedia"&&document.querySelectorAll("[data-wc-week-row=\\"2026-W47\\"] .wc-unknown").length===4'))
            check('draft_funding_not_added_no_false_verified_sap',cdp.js('document.querySelector("[data-wc-funding]").innerText.includes("Rp 500.000.000")&&document.querySelector("[data-wc-funding]").innerText.includes("Draft dikecualikan")&&!document.querySelector(".wc-kpis").innerText.includes("Rp 8.550.000.000")&&document.body.innerText.includes("SAP belum terhubung")'))
            value('[data-wc-week]','2026-W46')
            check('closed_actual_ar_negative_ap_positive',cdp.js('document.querySelector("[data-wc-insight=actual_ar]").innerText==="Rp 1.000.000.000"&&document.querySelector("[data-wc-insight=ar_variance]").innerText==="−Rp 200.000.000"&&document.querySelector("[data-wc-insight=ap_variance]").innerText==="Rp 200.000.000"'))
            cdp.js('window.ui06Sentinel="same-document";true')
            def tab(label,selector):
                click('[data-wc-tab='+json.dumps(label)+']')
                wait('!!document.querySelector("[data-wc-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")&&!!document.querySelector('+json.dumps(selector)+')')
            tab('Budget Mingguan','[data-wc-budget-form]')
            check('approved_fixture_locked_without_revision_bypass',cdp.js('document.querySelector("[data-wc-budget-ar]").disabled&&document.querySelector("[data-wc-save]").disabled&&document.querySelector("[data-wc-budget-error]").innerText.includes("terkunci")&&window.ui06Sentinel==="same-document"'))
            snapshot('07-approved-baseline-locked')
            value('[data-wc-week]','2026-W47')
            check('draft_requires_reason',cdp.js('!document.querySelector("[data-wc-budget-ar]").disabled&&document.querySelector("[data-wc-save]").disabled&&document.querySelector("[data-wc-budget-error]").innerText.includes("Alasan" )'))
            value('[data-wc-budget-reason]','Skenario penerimaan lokal','input')
            for invalid,expected in [('', 'kosong bukan nol'),('-1','rupiah bulat'),('0.5','rupiah bulat'),('1e3','rupiah bulat'),('9007199254740992','aritmetika aman')]:
                value('[data-wc-budget-ar]',invalid,'input')
                check('budget_reject_'+(invalid or 'blank'),cdp.js('document.querySelector("[data-wc-save]").disabled&&document.querySelector("[data-wc-budget-error]").innerText.includes('+json.dumps(expected)+')'))
            snapshot('08-invalid-budget')
            value('[data-wc-budget-ar]','0','input');check('explicit_zero_budget_is_valid',cdp.js('!document.querySelector("[data-wc-save]").disabled'))
            value('[data-wc-budget-ar]','1300000000','input');click('[data-wc-save]');click('[data-wc-save]')
            check('idempotent_browser_budget_separate_storage',cdp.js('JSON.parse(sessionStorage.getItem("faros.wc.synthetic-budget.v1")).status==="LOCAL_WC_BUDGET_SCENARIO_ONLY"&&document.querySelector("[data-wc-history-caption]").innerText.includes("(1)")&&document.querySelector("[data-wc-feedback]").innerText.includes("tidak digandakan")&&sessionStorage.getItem("faros.ap.synthetic-scenario.v1")===null'))
            check('budget_scenario_never_mutates_baseline_plans_actual_forecast',cdp.js('document.querySelector("[data-wc-baseline]").innerText.includes("Rp 1.200.000.000")&&document.querySelector("[data-wc-baseline]").innerText.includes("Rp 8.050.000.000")&&document.querySelector("[data-wc-kpi=ar]").innerText.includes("Rp 1.200.000.000")'))
            snapshot('09-budget-scenario-saved')
            value('[data-wc-budget-ar]','1400000000','input');cdp.js('window.originalSetItem=Storage.prototype.setItem;Storage.prototype.setItem=function(){throw new Error("QA storage denied")};true');click('[data-wc-save]')
            check('storage_failure_no_false_history_success',cdp.js('document.querySelector("[data-wc-feedback]").classList.contains("error")&&document.querySelector("[data-wc-feedback]").innerText.includes("Gagal menyimpan")&&document.querySelector("[data-wc-history-caption]").innerText.includes("(1)")&&!document.querySelector("[data-wc-save]").disabled'))
            cdp.js('Storage.prototype.setItem=originalSetItem;true');click('[data-wc-reset-budget]')
            check('reset_preserves_baseline_and_requires_new_reason',cdp.js('document.querySelector("[data-wc-budget-ar]").value==="1200000000"&&document.querySelector("[data-wc-save]").disabled'))
            value('[data-wc-week]','2026-W49');check('review_fixture_locked',cdp.js('document.querySelector("[data-wc-budget-ar]").disabled&&document.querySelector("[data-wc-save]").disabled'))
            value('[data-wc-company]','COMPANY_B')
            check('other_company_budget_unknown_no_stale_pmo_inputs',cdp.js('document.querySelector("[data-wc-budget-ar]").value===""&&document.querySelector("[data-wc-save]").disabled&&document.querySelector("[data-wc-baseline]").innerText.includes("Baseline tidak tersedia")&&document.querySelector("[data-wc-kpi=ar]").innerText.includes("Belum tersedia")'))
            value('[data-wc-company]','PMO');value('[data-wc-week]','2026-W47')
            tab('Saldo Cut-off','[data-wc-accounts]')
            check('pmo_two_accounts_fixture_not_live_verified',cdp.js('document.querySelectorAll("[data-wc-accounts] tbody tr").length===2&&document.querySelector("[data-wc-accounts]").innerText.includes("Rp 8.450.000.000")&&document.querySelector("main").innerText.includes("bukan verifikasi operasional")'))
            value('[data-wc-bank]','BCA');check('bank_filter_does_not_redistribute_company_budget',cdp.js('document.querySelectorAll("[data-wc-accounts] tbody tr").length===1&&document.querySelector("[data-wc-kpi=ar]").innerText.includes("Rp 1.200.000.000")&&document.querySelector("[data-wc-kpi=opening]").innerText.includes("Rp 8.450.000.000")'))
            value('[data-wc-bank]','');value('[data-wc-company]','COMPANY_B')
            check('provisional_missing_balance_never_zero_without_choice',cdp.js('document.querySelector("[data-wc-provisional-result]").innerText.includes("Saldo awal skenario: Belum tersedia")&&document.querySelector("[data-wc-accounts]").innerText.includes("Last-known Rp 1.200.000.000")&&!document.querySelector("[data-wc-provisional]").checked'))
            click('[data-wc-provisional]')
            check('explicit_provisional_choice_is_scenario_only_no_fake_forecast',cdp.js('document.querySelector("[data-wc-provisional-result]").innerText.includes("Saldo awal skenario: Rp 1.200.000.000")&&document.querySelector("[data-wc-provisional-result]").innerText.includes("bukan VERIFIED")&&document.querySelector("[data-wc-kpi=ending]").innerText.includes("Belum tersedia")'))
            snapshot('10-provisional-opt-in')
            value('[data-wc-company]','COMPANY_C')
            check('missing_cutoff_unknown_and_optin_resets',cdp.js('!document.querySelector("[data-wc-provisional]").checked&&document.querySelector("[data-wc-accounts]").innerText.includes("MISSING")&&document.querySelector("[data-wc-provisional-result]").innerText.includes("Belum tersedia")'))
            snapshot('11-missing-cutoff')
            value('[data-wc-company]','GROUP')
            check('group_partial_known_not_total_or_forecast',cdp.js('document.querySelectorAll("[data-wc-accounts] tbody tr").length===4&&document.querySelector("[data-wc-accounts]").innerText.includes("Subtotal diketahui (bukan total grup)")&&document.querySelector("[data-wc-accounts]").innerText.includes("Rp 8.450.000.000")&&document.querySelector("[data-wc-kpi=opening]").innerText.includes("Belum tersedia")&&document.querySelector("[data-wc-kpi=ending]").innerText.includes("Belum tersedia")'))
            snapshot('12-group-incomplete')
            value('[data-wc-company]','PMO');tab('Rencana AR','[data-wc-plan-table]')
            check('ar_plan_gross_weighted_distinct_from_budget',cdp.js('document.querySelectorAll(".wc-plan-table tbody tr").length===2&&document.querySelector("[data-wc-plan-total]").innerText.includes("Rp 1.200.000.000")&&document.querySelector("[data-wc-plan-total]").innerText.includes("Rp 1.035.000.000")'))
            click('[data-wc-document="AR-2611-001"]');check('document_context_truthful_no_sap_evidence',cdp.js('document.querySelector("[data-wc-plan-detail]").innerText.includes("AR-2611-001")&&document.querySelector("[data-wc-plan-detail]").innerText.includes("Bukti SAP asli belum tersedia")'))
            snapshot('13-ar-plan')
            value('[data-wc-plan-query]','nothing-local','input');check('plan_search_busy',cdp.js('document.querySelector("[data-wc-plan-table]").getAttribute("aria-busy")==="true"'))
            wait('!!document.querySelector("[data-wc-plan-table] .wc-empty")&&!document.querySelector("[data-wc-plan-table]").hasAttribute("aria-busy")')
            check('empty_plan_clears_document_and_preserves_focus',cdp.js('!document.querySelector("[data-wc-plan-detail]").innerText.includes("AR-2611-001")&&document.activeElement.matches("[data-wc-plan-query]")'))
            snapshot('14-empty-plan');value('[data-wc-plan-query]','','input');wait('document.querySelectorAll(".wc-plan-table tbody tr").length===2')
            value('[data-wc-week]','2026-W48');check('no_fabricated_document_plan_from_aggregate_budget',cdp.js('!!document.querySelector("[data-wc-plan-table] .wc-empty")&&document.querySelector("[data-wc-plan-total]").innerText.includes("belum tersedia")'))
            value('[data-wc-week]','2026-W47');tab('Rencana AP','[data-wc-plan-table]')
            check('ap_plan_two_priorities_1_6b_no_paid_inference',cdp.js('document.querySelectorAll(".wc-plan-table tbody tr").length===2&&document.querySelector("[data-wc-plan-total]").innerText.includes("Rp 1.600.000.000")&&document.querySelector("main").innerText.includes("High")&&document.querySelector("main").innerText.includes("Normal")'))
            snapshot('15-ap-plan');tab('Forecast','[data-wc-forecast]')
            check('five_week_rollforward_draft_excluded',cdp.js('document.querySelectorAll("[data-wc-forecast] tbody tr").length===5&&document.querySelector("[data-wc-forecast] tbody tr:nth-child(3)").innerText.includes("Rp 7.700.000.000")&&!document.querySelector("[data-wc-forecast]").innerText.includes("Rp 8.200.000.000")&&[...document.querySelectorAll("[data-wc-forecast] tbody tr td:nth-child(5)")].every(e=>e.innerText==="Rp 0")'))
            check('reserve_freecash_shortfall_unknown',cdp.js('document.querySelector("main").innerText.includes("Minimum cash, free cash dan shortfall terverifikasi: Belum tersedia")'))
            snapshot('16-forecast');value('[data-wc-company]','GROUP');check('group_forecast_unavailable_without_elimination',cdp.js('!!document.querySelector("[data-wc-forecast] .wc-empty")&&document.querySelector("[data-wc-chart]").innerText.includes("belum lengkap")'))
            value('[data-wc-company]','PMO');tab('Funding Holding','[data-wc-funding]')
            check('funding_draft_500m_approved_actual_unknown',cdp.js('document.querySelector("[data-wc-funding]").innerText.includes("Rp 500.000.000")&&document.querySelector("[data-wc-funding]").innerText.includes("Draft")&&document.querySelector(".wc-funding-boundary").innerText.includes("Kontribusi Draft ke forecast: Rp 0")&&document.querySelector(".wc-funding-boundary").innerText.includes("Belum tersedia")&&document.querySelector(".wc-primary").disabled'))
            snapshot('17-funding-draft');tab('Budget vs Actual','[data-wc-comparison]')
            check('comparison_original_baseline_future_unknown',cdp.js('document.querySelectorAll("[data-wc-comparison] tbody tr").length===5&&document.querySelector("[data-wc-comparison] tbody tr:nth-child(2)").innerText.includes("Rp 1.200.000.000")&&document.querySelector("[data-wc-comparison] tbody tr:nth-child(2)").innerText.includes("Belum tersedia")&&document.querySelector("[data-wc-coverage]").innerText.includes("1/5")'))
            snapshot('18-budget-vs-actual');tab('Laporan','.wc-report-grid')
            check('report_not_13_company_approved_fake_export',cdp.js('document.querySelector(".wc-report-grid").innerText.includes("bukan cakupan operasional 13 perusahaan")&&document.querySelector(".wc-report-grid button").disabled'))
            snapshot('19-report-unavailable')
            cdp.js('window.wcChecks=null;import("/js/wc-v3.js").then(m=>{const d=JSON.parse(document.querySelector("#wc-preview-data").textContent),w=d.weeks[1],scope=d.scope;let out={future:m.weekMetrics({...w,actual_ar:10,actual_ap:20},d.as_of),zero:m.weekMetrics({...d.weeks[0],actual_ar:0,actual_ap:0},d.as_of),missing:m.weekMetrics({...w,planned_ar:null},d.as_of),nonzeroFunding:m.weekMetrics({...w,funding:500000000},d.as_of),locked:m.budgetScenario(d,d.weeks[0],scope,"1","1","Reason").error,tooLong:m.budgetScenario(d,w,scope,"1","1","x".repeat(301)).error,unsafeSum:m.budgetScenario(d,w,scope,"9007199254740991","1","reason").error,invalidMaster:m.cutoffSummary([{company:d.company,status:"INVALID_MASTER",balance:123}],d.company,true),group:m.cutoffSummary(d.cutoff_accounts,"GROUP",true)};for(const key of ["company","source","environment","company_db","currency"])out[key]=m.budgetScenario(d,w,{...scope,[key]:"FOREIGN"},"1","1","reason").error;out.chain=d.weeks.every((w,i)=>i===0||w.beginning_balance===m.weekMetrics(d.weeks[i-1],d.as_of).ending);out.weekBounds=d.weeks.every(w=>new Date(w.start+"T00:00:00Z").getUTCDay()===1&&new Date(w.end+"T00:00:00Z").getUTCDay()===0&&(Date.parse(w.end)-Date.parse(w.start))/86400000===6);window.wcChecks=out;});true')
            wait('window.wcChecks!==null')
            check('presentation_future_actual_even_nonzero_input_stays_null',cdp.js('wcChecks.future.actual_ar===null&&wcChecks.future.actual_ap===null&&wcChecks.future.ar_variance===null&&wcChecks.future.ap_variance===null'))
            check('presentation_deliberate_actual_zero_not_missing',cdp.js('wcChecks.zero.actual_ar===0&&wcChecks.zero.actual_ap===0'))
            check('presentation_unknown_inputs_nonzero_unverified_funding_not_counted',cdp.js('wcChecks.missing.ending===null&&wcChecks.nonzeroFunding.ending===null'))
            check('presentation_invalid_master_and_group_not_eligible',cdp.js('wcChecks.invalidMaster.opening===null&&wcChecks.group.opening===null'))
            check('presentation_budget_scope_lock_reason_safe_sum_guards',cdp.js('["company","source","environment","company_db","currency"].every(k=>wcChecks[k].includes("di luar konteks"))&&wcChecks.locked.includes("terkunci")&&wcChecks.tooLong.includes("300")&&wcChecks.unsafeSum.includes("aritmetika aman")'))
            check('source_rollforward_and_monday_sunday_week_boundaries',cdp.js('wcChecks.chain&&wcChecks.weekBounds'))
            tab('Ringkasan','[data-wc-week-table]')
            stage='shared partial navigation and async'
            for module,ready in [('bank','bank'),('statements','statements'),('ar','ar'),('ap','ap')]:
                click('.v3-nav[href$="/workspace/'+module+'"]');wait('!!document.querySelector("[data-'+ready+'-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
                check('partial_wc_'+module,cdp.js('window.ui06Sentinel==="same-document"'))
            click('.v3-nav[href$="/dashboard"]');wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('partial_wc_dashboard',cdp.js('window.ui06Sentinel==="same-document"'))
            click('.v3-nav[href$="/workspace/working-capital"]');wait('!!document.querySelector("[data-wc-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
            cdp.js('window.originalFetch=fetch;window.fetchCount=0;window.fetch=(...a)=>{fetchCount++;return new Promise(r=>window.releaseFetch=()=>r(originalFetch(...a)))};true');click('.v3-refresh')
            check('actual_get_loading_and_disabled_refresh',cdp.js('document.querySelector("#premium-shell").getAttribute("aria-busy")==="true"&&document.querySelector(".v3-refresh").disabled&&!document.querySelector("[data-request-status]").hidden'))
            click('.v3-refresh');check('single_flight_refresh',cdp.js('fetchCount===1'));cdp.js('releaseFetch();true');wait('!!document.querySelector("[data-wc-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');cdp.js('window.fetch=originalFetch;true')
            check('success_no_sap_sync',cdp.js('document.querySelector("[data-preview-toast]").innerText.includes("Tidak ada sinkronisasi SAP")'));click('[data-dismiss-toast]')
            cdp.js('window.fetch=()=>Promise.reject(new Error("QA request denied"));true');click('.v3-refresh');wait('!!document.querySelector("[data-retry-preview]")&&!document.querySelector(".premium-shell-loading")')
            check('failed_get_retains_data_and_retry',cdp.js('document.querySelectorAll("[data-wc-week-row]").length===5&&document.querySelector("[data-request-status]").classList.contains("error")&&!document.querySelector(".v3-refresh").disabled'))
            snapshot('20-request-error');cdp.js('window.fetch=originalFetch;true');click('[data-retry-preview]');wait('!!document.querySelector("[data-wc-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('retry_recovers',True);click('[data-dismiss-toast]')
            stage='responsive shell'
            click('[data-v3-sidebar-toggle]');check('desktop_sidebar_collapses',cdp.js('document.querySelector("#v3-sidebar").getBoundingClientRect().width===78'));click('[data-v3-sidebar-toggle]')
            click('[data-v3-profile-toggle]');check('profile_uses_authenticated_user',cdp.js('!document.querySelector("#v3-profile-menu").hidden&&document.querySelector("#v3-profile-menu").innerText.includes("UI Reviewer")'));click('[data-v3-profile-toggle]')
            for width,height,mobile in [(1600,900,False),(1440,900,False),(1024,900,False),(390,844,True)]:
                cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':mobile})
                cdp.js('window.ui06OldDocument=true;true');cdp.call('Page.navigate',{'url':URL+'/workspace/working-capital'})
                wait('window.ui06OldDocument!==true&&!!document.querySelector("[data-wc-v3][data-ready=true]")&&document.readyState==="complete"')
                snapshot('21-wc-'+str(width),full=True);check('exact_viewport_'+str(width),cdp.js('innerWidth')==width)
                if width>=1251:check('all_five_weeks_visible_'+str(width),cdp.js('document.querySelector("[data-wc-week-row=\\"2026-W50\\"]").getBoundingClientRect().bottom<=document.querySelector(".wc-week-card").getBoundingClientRect().bottom-7'))
                if width>=1251:
                    for region in ['account','funding']:
                        check('desktop_'+region+'_subtotal_visible_'+str(width),cdp.js('document.querySelector(".wc-'+region+'-card .wc-total").getBoundingClientRect().bottom<=document.querySelector(".wc-'+region+'-card").getBoundingClientRect().bottom-5'))
            tab('Budget Mingguan','[data-wc-budget-form]')
            snapshot('22-budget-390',full=True)
            check('mobile_budget_inputs_stack_and_approval_disabled',cdp.js('getComputedStyle(document.querySelector(".wc-form-grid")).gridTemplateColumns.split(" ").length===1&&document.querySelector("[data-wc-budget-form] .wc-primary").disabled&&document.querySelector("[data-wc-save]").disabled'))
            check('mobile_hidden_nav_inert',cdp.js('document.querySelector("#v3-sidebar").inert'));click('[data-v3-sidebar-toggle]');check('mobile_drawer_opens',cdp.js('!document.querySelector("#v3-sidebar").inert'));click('[data-v3-sidebar-scrim]');check('mobile_drawer_closes',cdp.js('document.querySelector("#v3-sidebar").inert'))
            cdp.call('Page.navigate',{'url':URL+'/workspace/sap'});wait('!!document.querySelector(".empty-state")&&document.readyState==="complete"');check('UI07_not_implemented',cdp.js('!document.querySelector("#premium-shell")&&!document.querySelector("[data-wc-v3]")'))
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
    result = {'scope':'UI-06 V3 only','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'synthetic_qa_cleaned':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','synthetic_qa_cleaned']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
