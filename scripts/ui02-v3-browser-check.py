"""UI-02-only browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/ui-02-v3/2026-11-16' / MODE
URL = 'http://127.0.0.1:8876'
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
email = 'ui02-v3-qa@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8876)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8876', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-ui02-chrome-'))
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
    stage = 'dashboard preservation'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')
    snapshot('01-dashboard-preserved-1672x941')
    if MODE!='before':
        # Capture the protected Bank in the same fresh desktop context as its baseline,
        # before native PDF/mobile emulation can affect transient OS scrollbar painting.
        cdp.call('Page.navigate',{'url':URL+'/workspace/bank'})
        wait('!!document.querySelector("[data-allocation-total]")&&document.readyState==="complete"')
        snapshot('03-bank-preserved-1672x941')
        cdp.call('Page.navigate',{'url':URL+'/dashboard'})
        wait('!!document.querySelector("[data-dashboard-v3][data-ready=true]")')
    cdp.js('window.ui02Sentinel="same-document";true')
    if MODE=='before':
        cdp.call('Page.navigate', {'url': URL + '/workspace/statements'})
        wait('!!document.querySelector(".module-tabs") && document.readyState==="complete"')
        snapshot('02-statements-1672x941')
        check('six_foundation_tabs', cdp.js('document.querySelectorAll(".module-tabs a").length===6'))
    else:
        click('.v3-nav[href$="/workspace/statements"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && !document.querySelector(".premium-shell-loading")')
        check('dashboard_statements_partial_navigation',cdp.js('window.ui02Sentinel==="same-document"'))
        wait('document.querySelector("[data-st-page-image]").complete && document.querySelector("[data-st-page-image]").naturalWidth>0')
        snapshot('02-statements-1672x941')
        check('readable_vector_and_pdf_bytes',cdp.js('document.querySelector("[data-st-page-image]").naturalWidth===595&&!document.querySelector("[data-st-page-image]").hidden'))
        check('six_tabs_four_kpis',cdp.js('document.querySelectorAll(".st-tabs a").length===6&&document.querySelectorAll(".st-kpis .v3-kpi").length===4'))
        check('approved_unavailable_and_local_disclosure',cdp.js('document.querySelector(".st-kpis").innerText.includes("Belum tersedia")&&document.querySelector("[data-st-source]")===null&&document.querySelector(".v3-simulation-label").innerText.includes("SIMULASI LOKAL")'))
        check('eight_local_emails',cdp.js('document.querySelectorAll("[data-st-email-rows] tr").length===8'))
        check('pdf_real_sample_blob',cdp.js('document.querySelector("[data-st-pdf-frame]").src.startsWith("blob:"+location.origin)&&atob(JSON.parse(document.querySelector("#statement-preview-data").textContent).samples.pdf.base64).startsWith("%PDF-")'))
        check('matching_extraction_and_balance',cdp.js('document.querySelectorAll("[data-st-extracted-rows] tr").length===3&&document.querySelector("[data-st-balance-state]").innerText==="Seimbang \u00b7 contoh"&&document.querySelector("[data-st-confidence]").innerText.includes("98%")'))
        geometry=cdp.js("Object.fromEntries(['header','kpis','tabs','workspace','inbox','detail','results'].map(n=>{let r=document.querySelector('[data-st-geometry='+n+']').getBoundingClientRect();return[n,{x:r.x,y:r.y,width:r.width,height:r.height}]}))")
        (OUT/'geometry.json').write_text(json.dumps(geometry,indent=2),encoding='utf8')
        check('reference_fold_fits',cdp.js('document.documentElement.scrollHeight===941&&document.querySelector(".st-workspace").getBoundingClientRect().bottom<=923'))
        value('[data-st-pdf-zoom]','100');check('vector_zoom_works',cdp.js('document.querySelector("[data-st-page-image]").style.width==="595px"'))
        value('[data-st-pdf-zoom]','page-width')
        click('[data-st-native-pdf]');check('native_pdf_mode_available',cdp.js('!document.querySelector("[data-st-pdf-frame]").hidden&&document.querySelector("[data-st-page-image]").hidden'))
        click('[data-st-native-pdf]')
        click('[data-st-select-email="E02"]')
        check('no_stale_pdf_or_ocr_for_spreadsheet',cdp.js('document.querySelector("[data-st-pdf-frame]").hidden&&!document.querySelector("[data-st-confidence]").innerText.includes("98%")&&document.querySelectorAll("[data-st-extracted-rows] tr").length===0&&document.querySelector("[data-st-identity]").innerText.includes("tidak di-OCR")'))
        snapshot('04-spreadsheet-no-ocr')
        click('[data-st-select-email="E01"]')
        fallback_restored=cdp.js('!document.querySelector("[data-st-pdf-fallback]").disabled')
        click('[data-st-select-attachment="A03"]')
        check('missing_pdf_fields_and_correct_download_context',fallback_restored and cdp.js('document.querySelector("[data-st-identity]").innerText.includes("Belum tersedia")&&document.querySelector("[data-st-balance-state]").innerText==="Belum tersedia"&&document.querySelector("[data-st-pdf-frame]").hidden'))
        value('[data-st-query]','nothing-found-local-xyz','input')
        wait('document.querySelector("[data-st-email-empty]").hidden===false')
        check('empty_filter_clears_details',cdp.js('document.querySelectorAll("[data-st-email-rows] tr").length===0&&document.querySelector("[data-st-message-detail]").innerText.includes("Belum ada email")&&document.querySelector("[data-st-pdf-frame]").hidden'))
        check('debounced_search_retains_focus',cdp.js('document.activeElement.matches("[data-st-query]")'))
        snapshot('05-empty-search')
        cdp.js('document.querySelector("[data-st-filter-form]").reset();true')
        click('[data-st-toggle-filters]');value('[data-st-status]','Baru');value('[data-st-bank]','BCA');value('[data-st-format]','PDF')
        check('combined_fixture_filters',cdp.js('document.querySelectorAll("[data-st-email-rows] tr").length===2'))
        cdp.js('document.querySelector("[data-st-filter-form]").reset();true')
        value('[data-st-page-size]','5');click('[data-st-page-next]')
        check('fixture_pagination',cdp.js('document.querySelectorAll("[data-st-email-rows] tr").length===3&&document.querySelector("[data-st-page-number]").innerText==="2"'))
        cdp.js('document.querySelector("[data-st-filter-form]").reset();true')
        stage='mapping tab'
        click('[data-st-tab="Spreadsheet Mapping"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!!document.querySelector("[data-st-mapping-form]")&&!document.querySelector(".premium-shell-loading")')
        check('mapping_no_full_reload',cdp.js('window.ui02Sentinel==="same-document"&&document.querySelectorAll("[data-st-map]").length===6'))
        click('[data-st-validate-mapping]')
        check('mapping_success_not_import',cdp.js('document.querySelector("[data-st-mapping-result]").innerText.includes("Pemeriksaan tampilan berhasil")&&document.querySelector("[data-st-mapping-result]").innerText.includes("Belum ada parsing/import")'))
        snapshot('06-spreadsheet-mapping')
        value('[data-st-map="credit"]','3');click('[data-st-validate-mapping]')
        check('duplicate_mapping_rejected',cdp.js('document.querySelector("[data-st-mapping-result]").classList.contains("error")&&document.querySelector("[data-st-mapping-result]").innerText.includes("beberapa field")'))
        snapshot('07-mapping-error')
        value('[data-st-map="credit"]','4');value('[data-st-map="date"]','');click('[data-st-validate-mapping]')
        check('missing_mapping_rejected',cdp.js('document.querySelector("[data-st-mapping-result]").classList.contains("error")'))
        value('[data-st-map="date"]','0');value('[data-st-date-format]','iso');click('[data-st-validate-mapping]')
        check('incorrect_date_format_rejected',cdp.js('document.querySelector("[data-st-mapping-result]").innerText.includes("Format tanggal tidak sesuai")'))
        value('[data-st-date-format]','dmy');value('[data-st-map="description"]','3');value('[data-st-map="debit"]','2');click('[data-st-validate-mapping]')
        check('nonnumeric_money_mapping_rejected',cdp.js('document.querySelector("[data-st-mapping-result]").innerText.includes("numerik rupiah")'))
        value('[data-st-map="description"]','2');value('[data-st-map="debit"]','3');click('[data-st-header]');click('[data-st-validate-mapping]')
        check('header_required',cdp.js('document.querySelector("[data-st-mapping-result]").innerText.includes("header terlebih dahulu")'))
        click('[data-st-header]');value('[data-st-sheet]','biaya')
        check('sheet_selection_changes_preview',cdp.js('document.querySelectorAll("[data-st-sheet-rows] tr").length===1'))
        stage='upload metadata'
        click('[data-st-tab="Upload Manual"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!!document.querySelector("[data-st-local-file]")&&!document.querySelector(".premium-shell-loading")')
        cdp.js('(()=>{let d=new DataTransfer();d.items.add(new File(["synthetic"],"sample.pdf",{type:"application/pdf"}));let e=document.querySelector("[data-st-local-file]");e.files=d.files;e.dispatchEvent(new Event("change",{bubbles:true}));return true})()')
        check('file_stays_local_metadata_only',cdp.js('document.querySelector("[data-st-upload-result]").innerText.includes("tidak diunggah")&&document.querySelector("[data-st-upload-form] button").disabled'))
        snapshot('08-upload-local')
        cdp.js('(()=>{let d=new DataTransfer();d.items.add(new File(["synthetic"],"invalid.exe"));let e=document.querySelector("[data-st-local-file]");e.files=d.files;e.dispatchEvent(new Event("change",{bubbles:true}));return true})()')
        check('unsupported_upload_error',cdp.js('document.querySelector("[data-st-upload-result]").getAttribute("role")==="alert"&&document.querySelector("[data-st-upload-result]").innerText.includes("tidak didukung")'))
        stage='pdf correction'
        click('[data-st-tab="PDF OCR Review"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!!document.querySelector("[data-st-correction-form]")&&!document.querySelector(".premium-shell-loading")')
        click('[data-st-check-correction]')
        check('balance_check_is_local_only',cdp.js('document.querySelector("[data-st-correction-result]").innerText.includes("seimbang")&&document.querySelector("[data-st-correction-result]").innerText.includes("Tidak disimpan")'))
        value('[data-st-correct-opening]','', 'input');click('[data-st-check-correction]')
        blank_rejected=cdp.js('document.querySelector("[data-st-correction-result]").classList.contains("error")&&document.querySelector("[data-st-correction-result]").innerText.includes("kosong bukan nol")')
        value('[data-st-correct-opening]','9007199254740991','input');click('[data-st-check-correction]')
        check('missing_and_overflow_balance_rejected',blank_rejected and cdp.js('document.querySelector("[data-st-correction-result]").classList.contains("error")&&document.querySelector("[data-st-correction-result]").innerText.includes("batas aritmetika aman")'))
        value('[data-st-correct-opening]','125000000','input');value('[data-st-correct-closing]','131975001','input');click('[data-st-check-correction]')
        check('balance_difference_visible',cdp.js('document.querySelector("[data-st-correction-result]").innerText.includes("Rp 1")&&document.querySelector("[data-st-correction-result]").classList.contains("error")'))
        snapshot('09-pdf-correction')
        stage='approval and history'
        click('[data-st-tab="Review & Approval"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!!document.querySelector(".st-approval-pipeline")&&!document.querySelector(".premium-shell-loading")')
        check('approval_pipeline_no_bypass',cdp.js('document.querySelectorAll(".st-action-row button[disabled]").length===2&&document.querySelectorAll(".st-approval-pipeline li").length===5&&document.querySelector(".st-validation-card").innerText.includes("tidak sama dengan Bank Matched")'))
        snapshot('10-validation-disabled')
        click('[data-st-tab="Riwayat"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&document.title.includes("Rekening Koran")&&!document.querySelector(".premium-shell-loading")')
        check('history_illustrative_not_real_job',cdp.js('document.querySelector(".st-tab-content").innerText.includes("bukan audit import aktual")&&document.querySelector(".st-tab-content").innerText.includes("tidak benar-benar")===false'))
        snapshot('11-history')
        click('[data-st-tab="Email Inbox"]')
        wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!!document.querySelector("[data-st-email-rows]")&&!document.querySelector(".premium-shell-loading")')
        stage='async refresh'
        cdp.js('window.originalFetch=fetch;window.fetchCount=0;window.fetch=(...a)=>{fetchCount++;return new Promise(r=>window.releaseFetch=()=>r(originalFetch(...a)))};true')
        click('.v3-refresh')
        check('pending_loading_disables_actions',cdp.js('document.querySelector("#premium-shell").getAttribute("aria-busy")==="true"&&document.querySelectorAll("[data-refresh-preview]:disabled").length===2&&!document.querySelector("[data-request-status]").hidden'))
        click('.v3-refresh');check('single_flight_refresh',cdp.js('fetchCount===1'))
        cdp.js('releaseFetch();true');wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")')
        cdp.js('window.fetch=originalFetch;true')
        check('refresh_success_not_email_fetch',cdp.js('document.querySelector("[data-preview-toast]").innerText.includes("Tidak ada sinkronisasi SAP")'))
        click('[data-dismiss-toast]')
        cdp.js('window.fetch=()=>Promise.reject(new Error("QA request denied"));true');click('.v3-refresh')
        wait('!!document.querySelector("[data-retry-preview]")&&!document.querySelector(".premium-shell-loading")')
        check('failed_get_keeps_previous_data',cdp.js('document.querySelectorAll("[data-st-email-rows] tr").length===8&&document.querySelector("[data-request-status]").classList.contains("error")'))
        snapshot('12-request-error')
        cdp.js('window.fetch=originalFetch;true');click('[data-retry-preview]');wait('!!document.querySelector("[data-statements-v3][data-ready=true]")&&!document.querySelector(".premium-shell-loading")');check('retry_recovers',True)
        click('[data-dismiss-toast]')
        stage='responsive'
        for width,height,mobile in [(1600,900,False),(1440,900,False),(1024,900,False),(390,844,True)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':mobile})
            snapshot('13-statements-'+str(width),full=True)
            check('exact_viewport_'+str(width),cdp.js('innerWidth')==width,cdp.js('({innerWidth,scrollWidth:document.documentElement.scrollWidth})'))
        check('mobile_hidden_nav_inert',cdp.js('document.querySelector("#v3-sidebar").inert'))
        click('[data-v3-sidebar-toggle]');check('mobile_nav_opens',cdp.js('document.querySelector("#premium-shell").classList.contains("v3-mobile-open")&&!document.querySelector("#v3-sidebar").inert'))
        click('[data-v3-sidebar-scrim]');check('mobile_nav_dismisses',cdp.js('document.querySelector("#v3-sidebar").inert'))
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    stage='bank preservation'
    cdp.call('Page.navigate', {'url': URL + '/workspace/bank'})
    wait('!!document.querySelector("[data-allocation-total]") && document.readyState==="complete"')
    if MODE=='before':snapshot('03-bank-preserved-1672x941')
    if MODE!='before':
        check('bank_still_old_layout_and_disabled_approval',cdp.js('document.querySelector(".premium-sidebar").getBoundingClientRect().width===230&&document.querySelector("[aria-describedby=approval-unavailable]").disabled'))
        cdp.call('Page.navigate',{'url':URL+'/workspace/ar'});wait('!!document.querySelector(".empty-state")&&document.readyState==="complete"');check('UI03_and_later_not_implemented',cdp.js('!document.querySelector("#premium-shell")&&!document.querySelector("[data-statements-v3]")'))
except Exception as error:
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_js_runtime_errors', not ERRORS, ERRORS)
        check('no_remote_or_business_requests', all(u.startswith(URL + '/') or u.startswith('blob:'+URL+'/') or u.startswith('chrome-extension:') or u=='about:blank' for u in REQUESTS) and not any(any(t in u for t in ['/approve','/reconcile','/sap/sync','/statements/upload','/statements/fetch','/statements/ocr']) for u in REQUESTS), sorted(set(REQUESTS)))
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server:
        server.terminate();server.wait(timeout=10);log.close()
    if created:
        cleaned = php("$u=App\\Models\\User::where('email','" + email + "')->first();if($u){Illuminate\\Support\\Facades\\DB::table('auth_events')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->delete();}echo json_encode(['cleaned'=>!App\\Models\\User::where('email','" + email + "')->exists()]);")['cleaned']
    result = {'scope':'UI-02 V3 only','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'synthetic_qa_cleaned':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','synthetic_qa_cleaned']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
