"""Phase09 Working Capital browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
MODE = 'before' if '--baseline' in sys.argv else 'first' if '--first' in sys.argv else 'review' if '--review' in sys.argv else 'verified' if '--verified' in sys.argv else 'delivery' if '--delivery' in sys.argv else 'complete' if '--complete' in sys.argv else 'final' if '--final' in sys.argv else 'first'
OUT = ROOT / 'docs/evidence/phase-09/2026-11-17/browser' / MODE
URL = 'http://127.0.0.1:8881'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
definitions = [n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
transport=ast.unparse(ast.Module(body=definitions,type_ignores=[])).replace("'Chrome DevTools command failed: ' + method", "'Chrome DevTools command failed: ' + method + ' (' + str(message.get('error',{}).get('message','unknown')) + ')'")
exec(compile(transport, '<existing-qa-transport>', 'exec'), globals())


def check(name, passed, detail=''):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL', 'detail': detail})


def wait(expression):
    for _ in range(240):
        try:
            if cdp.js(expression):
                return
        except RuntimeError as error:
            if 'Chrome DevTools command failed: Runtime.evaluate' not in str(error):raise
            # Document navigation may destroy the previous execution context; re-evaluate actual readiness.
        time.sleep(.025)
    diagnosis=cdp.js("({path:location.pathname,title:document.title,body:document.body.innerText.slice(400,3800),query:location.search,image:document.querySelector('[data-private-pdf-image]')?.outerHTML,sap:!!document.querySelector('[data-sap-v3]'),ready:document.querySelector('#premium-shell')?.dataset.ready,request:document.querySelector('[data-request-status]')?.innerText})"); (OUT/'readiness-diagnostic.json').write_text(json.dumps(diagnosis,ensure_ascii=False,indent=2),encoding='utf8')
    raise RuntimeError('Timed out: ' + stage)


def click(selector):
    cdp.js('document.querySelector(' + json.dumps(selector) + ').click();true')


def value(selector, text, event='change'):
    cdp.js('(()=>{let e=document.querySelector(' + json.dumps(selector) + ');e.focus();e.value=' + json.dumps(text) + ';e.dispatchEvent(new Event(' + json.dumps(event) + ',{bubbles:true}));return true})()')


def snapshot(name, full=False):
    if full:cdp.js('window.scrollTo(0,0);true')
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
cleanup_failure = None
failure = None
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
password = secrets.token_hex(18) + 'Qa1!'
email = 'phase05-'+secrets.token_hex(5)+'@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8881)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    fixture=php("$fixture=require '../scripts/qa-finance-fixture.php';echo json_encode($fixture->seedCash("+json.dumps(password)+"));")
    email=fixture['actors']['admin']['email'];created=True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    env['FAROS_SAP_LOCAL_CURRENCIES_JSON']=json.dumps({str(fixture['source_id']):'IDR',str(fixture['peer_source_id']):'IDR'})
    server_app = Path(json.loads((ROOT/'docs/evidence/phase-02/2026-11-16/precode-preview.json').read_text())['checkout']) if MODE=='before' else APP
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8881', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=server_app / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-control-chrome-'))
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
    stage = 'preserved pages and administration'
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')

    def login(actor):
        cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true")
        wait('location.pathname==="/login" && !!document.querySelector("#email")')
        value('#email',fixture['actors'][actor]['email'],'input');value('#password',password,'input');cdp.js("document.querySelector('form').requestSubmit();true");wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')



    stage='accepted financial previews'
    for module,name in [(None,'01-dashboard'),('statements','02-statements'),('bank','03-bank'),('ar','04-ar'),('ap','05-ap'),('working-capital','06-wc')]:
        cdp.call('Page.navigate',{'url':URL+('/dashboard' if module is None else '/workspace/'+module)});wait('!!document.querySelector("#premium-shell[data-ready=true]")');snapshot(name+'-preserved-1672x941')
    login('maker')
    parameters={'mode':'operational','environment':'Testing','company':fixture['company_id'],'cutoff':fixture['cutoff'],'as_of':fixture['as_of'],'weeks':2}
    def capital(tab='Ringkasan',**extra):return URL+'/workspace/working-capital?'+urllib.parse.urlencode(parameters|{'tab':tab}|extra)
    def goto(url):cdp.call('Page.navigate',{'url':url});wait('!!document.querySelector("[data-operations-v3][data-ready=true] [data-cash-operations]")')
    def submit(selector):cdp.js('document.querySelector('+json.dumps(selector)+').requestSubmit();true')
    stage='nine tabs and partial navigation'
    goto(capital());snapshot('07-working-capital-before',True)
    origin=cdp.js('performance.timeOrigin');click('.control-tabs a:nth-child(2)');wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.body.innerText.includes("Saldo Cut-off per Rekening")');check('partial_navigation_keeps_document',cdp.js('performance.timeOrigin')==origin)
    for i,tab in enumerate(['Ringkasan','Saldo Cut-off','Budget Mingguan','Rencana AR','Rencana AP','Forecast','Funding Holding','Budget vs Actual','Laporan']):
        goto(capital(tab));snapshot('08-tab-'+str(i+1));check('operational_tab_'+tab,cdp.js('!!document.querySelector("[data-cash-operations]") && !document.querySelector("#wc-preview-data")'))
    stage='budget draft with separate source lines'
    goto(capital('Budget Mingguan'))
    form='form[data-cash-budget] '
    for name,v in [('budget_ar','120000'),('budget_ap','160000'),('minimum_cash','100000')]:value(form+'input[name='+name+']',v,'input')
    value(form+'textarea[name=reason]','SYNTHETIC HTTP BUDGET','input')
    import datetime
    expected=(datetime.date.fromisoformat(fixture['week_start'])+datetime.timedelta(days=2)).isoformat()
    for i,(module,amount) in enumerate([('ar','50000'),('ap','30000')]):
        click('[data-cash-add-line]');selector=f'[data-cash-lines] .cash-plan-editor:nth-child({i+1}) '
        idx=cdp.js('JSON.parse(document.querySelector("[data-cash-candidates]").textContent).candidates.findIndex(c=>c.module==='+json.dumps(module)+')')
        value(selector+'[data-cash-candidate]',str(idx));value(selector+'input[name$="[amount]"]',amount,'input');value(selector+'input[name$="[expected_date]"]',expected,'input')
    cdp.js('document.querySelector("[name=plans_confirmed]").checked=true;true');snapshot('09-budget-editor',True)
    cdp.js('let f=document.querySelector("[data-cash-budget]");f.requestSubmit();f.requestSubmit();true')
    wait('!!document.querySelector("[data-cash-operations]") && !!document.querySelector("[data-cash-case]")');case_id=cdp.js('document.querySelector("[data-cash-case]").dataset.cashCase');case_url=cdp.js('location.href');snapshot('10-budget-draft',True)
    check('double_submit_single_case',php("echo json_encode(App\\Models\\CashWorkflow::where('company_id',"+str(fixture['company_id'])+")->where('kind','budget')->count()===1);"))
    def flow(case_id,case_url,prefix):
        check(prefix+'_maker_no_approve',cdp.js('document.querySelector('+json.dumps('form[action$="/capital/cases/'+case_id+'/approve"] button')+').disabled'))
        submit('form[action$="/capital/cases/'+case_id+'/submit"]');wait('!!document.querySelector("#premium-shell[data-ready=true] [data-cash-case]") && document.querySelector("[data-cash-case]").innerText.includes("submitted")')
        for actor,action,status in [('reviewer','review','reviewed'),('approver','approve','approved')]:
            login(actor);goto(case_url);check(prefix+'_'+action+'_enabled',cdp.js('!document.querySelector('+json.dumps('form[action$="/capital/cases/'+case_id+'/'+action+'"] button')+').disabled'))
            submit('form[action$="/capital/cases/'+case_id+'/'+action+'"]');wait('!!document.querySelector("#premium-shell[data-ready=true] [data-cash-case]") && document.querySelector("[data-cash-case]").innerText.includes('+json.dumps(status)+')');snapshot(prefix+'-'+status,True)
    flow(case_id,case_url,'11-budget')
    config={'sap.local_currencies':{str(fixture['source_id']):'IDR',str(fixture['peer_source_id']):'IDR'}}
    code="config(json_decode('"+json.dumps(config)+"',true));$svc=app(App\\Services\\WorkingCapital\\CashReportService::class);$d=$svc->parameters(App\\Models\\User::findOrFail("+str(fixture['actors']['maker']['id'])+"),json_decode('"+json.dumps({'company_ids':[fixture['company_id']],'environment':'Testing','currency':'IDR','cutoff':fixture['cutoff'],'as_of':fixture['as_of'],'weeks':1,'bank_account_id':None,'include_provisional':False})+"',true));echo json_encode($svc->calculate($d)['rows'][0]);"
    proof=php(code);check('budget_plan_actual_separate',proof['budget_ar']=='120000.0000' and proof['planned_ar']=='40000.0000' and proof['planned_ap']=='30000.0000' and proof['ending']=='910000.0000' and proof['actual']['ar'] is None)
    stage='new budget revision preserves baseline'
    login('maker');goto(case_url);click('[data-cash-case] a');wait('new URL(location.href).searchParams.has("copy_id") && !!document.querySelector("#premium-shell[data-ready=true] [data-cash-budget]") && document.querySelector("[data-cash-lines]").children.length===2');check('revision_restores_plan_lines',cdp.js('document.querySelector("[data-cash-lines]").children.length')==2)
    value(form+'input[name=budget_ar]','250000','input');value(form+'textarea[name=reason]','SYNTHETIC REFORECAST DRAFT','input');cdp.js('document.querySelector("[name=plans_confirmed]").checked=true;true');submit('form[data-cash-budget]');wait('!!document.querySelector("[data-cash-case]") && document.querySelector("[data-cash-case]").innerText.includes("draft")');snapshot('12-reforecast-new-draft',True)
    check('approved_baseline_remains',php("echo json_encode(App\\Models\\CashSnapshot::where('cash_workflow_id','"+case_id+"')->sole()->payload['input']['data']['budget_ar']==='120000.0000');"))
    stage='funding negative amount and independent approval'
    goto(capital('Funding Holding',company='all'));fund='form[action$="/capital/cases/funding"] '
    def fill_funding(amount):
        value(fund+'select[name=bank_account_id]',str(fixture['account_id']));value(fund+'select[name=target_account_id]',str(fixture['peer_account_id']));value(fund+'input[name=expected_date]',expected,'input');value(fund+'input[name=amount]',amount,'input');value(fund+'textarea[name=reason]','SYNTHETIC FUNDING HTTP','input')
    fill_funding('-1');submit(fund.strip());wait('!!document.querySelector("#premium-shell[data-ready=true]") && !!document.querySelector(".control-error")');snapshot('13-funding-negative',True)
    fill_funding('300000');submit(fund.strip());wait('!!document.querySelector("[data-cash-case]") && document.querySelector("[data-cash-case]").innerText.includes("funding")');fid=cdp.js('document.querySelector("[data-cash-case]").dataset.cashCase');furl=cdp.js('location.href');flow(fid,furl,'14-funding')
    group_parameters={'company_ids':fixture['company_ids'],'environment':'Testing','currency':'IDR','cutoff':fixture['cutoff'],'as_of':fixture['as_of'],'weeks':1,'bank_account_id':None,'include_provisional':False}
    group_proof=php("config(json_decode('"+json.dumps(config)+"',true));$svc=app(App\\Services\\WorkingCapital\\CashReportService::class);$d=$svc->parameters(App\\Models\\User::findOrFail("+str(fixture['actors']['maker']['id'])+"),json_decode('"+json.dumps(group_parameters)+"',true));echo json_encode($svc->calculate($d)['group'][0]);")
    check('http_funding_two_legs_eliminated',group_proof['ending']=='1810000.0000' and group_proof['funding_net']=='0.0000' and group_proof['internal_funding_eliminated']=='300000.0000',group_proof)
    stage='private immutable report export'
    goto(capital('Laporan',company='all'));submit('form[action$="/capital/reports"]');wait('!!document.querySelector("#premium-shell[data-ready=true]") && new URL(location.href).searchParams.has("report_id")');snapshot('15-report-snapshot',True)
    link=cdp.js("document.querySelector('a[href$=export]')?.href");check('manager_export_available',bool(link))
    if link:check('private_csv_export',cdp.js('fetch('+json.dumps(link)+').then(async r=>({status:r.status,cache:r.headers.get("cache-control"),text:await r.text()}))')['status']==200)
    for width,height in [(1440,900),(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});snapshot('16-responsive-'+str(width),True)
    stage='actual concurrent funding approvals and bounded performance'
    import importlib.util
    spec=importlib.util.spec_from_file_location('qa_cash_race',ROOT/'scripts/qa-cash-concurrency.py');race_module=importlib.util.module_from_spec(spec);spec.loader.exec_module(race_module)
    race=race_module.run_race(php,fixture,APP,PHP,OUT);check('two_process_funding_capacity',race['passed'],race)
    check('audit_valid',php("echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());"))
except Exception as error:
    if cdp:
        try:snapshot('failure-state',True)
        except Exception:pass
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_js_runtime_errors', not ERRORS, ERRORS)
        check('no_external_requests', all(u.startswith(URL + '/') or u.startswith('blob:'+URL+'/') or u.startswith('chrome-extension:') or u.startswith('data:image/svg+xml;base64,') or u=='about:blank' for u in REQUESTS))
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server:
        server.terminate();server.wait(timeout=10);log.close()


    if created:
        actor_ids=[a['id'] for a in fixture['actors'].values()]
        try:
            cleaned=php("$ids="+json.dumps(actor_ids)+";$companies="+json.dumps(fixture['company_ids'])+";Illuminate\\Support\\Facades\\DB::transaction(function()use($ids,$companies){foreach($companies as $companyId){$c=App\\Models\\Company::findOrFail($companyId);if(!str_starts_with($c->company_code,'QAF_'))throw new RuntimeException('QA_SCOPE_REQUIRED');App\\Models\\BankAccount::where('company_id',$companyId)->update(['is_active'=>false]);App\\Models\\SapDataSource::where('company_id',$companyId)->update(['is_active'=>false]);$c->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.configuration_retired','company',$c->id,companyId:$c->id,after:['is_active'=>false]);} $all=array_values(array_unique(array_merge($ids,Illuminate\\Support\\Facades\\DB::table('user_company_access')->whereIn('company_id',$companies)->pluck('user_id')->all())));foreach($all as $id){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$id)->delete();Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$id)->delete();App\\Models\\User::findOrFail($id)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$id,$id,after:['is_active'=>false]);}});echo json_encode(true);")
        except Exception as cleanup_error:
            cleanup_failure=type(cleanup_error).__name__
            failure=failure or {'stage':'qa cleanup','error':cleanup_failure}
    result = {'scope':'Phase09/WorkingCapital','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'qa_identity_retired':cleaned,'cleanup_failure':cleanup_failure}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','qa_identity_retired']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
