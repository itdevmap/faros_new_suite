"""Phase04/Intake browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
MODE = 'before' if '--baseline' in sys.argv else 'first' if '--first' in sys.argv else 'review' if '--review' in sys.argv else 'final'
OUT = ROOT / 'docs/evidence/phase-08/2026-11-17/browser/holding' / MODE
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
email = 'phase05-'+secrets.token_hex(5)+'@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8881)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    fixture=php("$fixture=require '../scripts/qa-finance-fixture.php';echo json_encode($fixture->seedHolding("+json.dumps(password)+"));")
    email=fixture['actors']['admin']['email'];created=True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    env['FAROS_SAP_LOCAL_CURRENCIES_JSON']=json.dumps({str(fixture['source_id']):'IDR',str(fixture['holding_source_id']):'IDR'})
    env['FAROS_SAP_HOLDING_CLEARING_JSON']=json.dumps({str(fixture['source_id']):{str(fixture['holding_company_id']):'DUE_HOLDING'}})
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


    stage='two-source Holding workspace'
    login('maker')
    doc_url=URL+'/workspace/ap?'+urllib.parse.urlencode({'mode':'operational','environment':'Testing','source_id':fixture['source_id'],'snapshot_id':fixture['sap_snapshot_id'],'cutoff':'2026-11-02','currency':'IDR','control_account':'AP_GL','tab':'Alokasi'})
    cdp.call('Page.navigate',{'url':doc_url});wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
    cdp.js('[...document.querySelectorAll("details")].forEach(d=>d.open=true);true')
    check('independent_clearing_visible',cdp.js("document.body.innerText.includes('ir:4:400:0') && document.body.innerText.includes('Lunas dari bukti tersedia') && document.body.innerText.includes('SKENARIO SINTETIS TESTING')"))
    check('authorized_bank_selector',cdp.js('!!document.querySelector("select[name=bank_transaction_id]") && [...document.querySelector("select[name=bank_transaction_id]").options].some(o=>o.value==='+json.dumps(fixture['bank_transaction_id'])+')'))
    snapshot('01-two-source-evidence',True)
    def fill(amount):
        value('form[action$="/holding/cases"] select[name=ap_snapshot_id]',fixture['ap_snapshot_id'])
        value('form[action$="/holding/cases"] select[name=bank_transaction_id]',fixture['bank_transaction_id'])
        value('form[action$="/holding/cases"] input[name=invoice_key]','100','input');value('form[action$="/holding/cases"] input[name=application_key]','ir:4:400:0','input');value('form[action$="/holding/cases"] input[name=amount]',amount,'input')
    stage='excess Holding amount rejected'
    fill('300000.0001');cdp.js("document.querySelector('form[action$=\"/holding/cases\"]').requestSubmit();true")
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.body.innerText.includes("Nominal melebihi sisa atribusi")')
    snapshot('02-capacity-error')
    check('overclaim_no_rows',php("echo json_encode(App\\Models\\HoldingPaymentLink::where('bank_transaction_id','"+fixture['bank_transaction_id']+"')->count()===0);"))
    stage='partial attribution real draft and independent approvals'
    fill('150000');cdp.js("document.querySelector('form[action$=\"/holding/cases\"]').requestSubmit();true")
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && new URL(location.href).searchParams.has("holding_case_id")')
    case_id=cdp.js('new URL(location.href).searchParams.get("holding_case_id")');case_url=cdp.js('location.href');snapshot('03-holding-draft',True)
    check('maker_no_approval',cdp.js("[...document.forms].find(f=>f.action.endsWith('/holding/cases/"+case_id+"/approve')).querySelector('button').disabled"))
    cdp.js("[...document.forms].find(f=>f.action.endsWith('/holding/cases/"+case_id+"/submit')).requestSubmit();true")
    wait("!!document.querySelector('[data-operations-v3][data-ready=true]') && document.body.innerText.includes('Menunggu Review')")
    snapshot('04-holding-submitted')
    for actor,action,name in [('reviewer','review','05-two-company-review'),('approver','approve','06-two-company-approval')]:
        stage=action;login(actor);cdp.call('Page.navigate',{'url':case_url});wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
        check(action+'_independent_enabled',cdp.js("![...document.forms].find(f=>f.action.endsWith('/holding/cases/"+case_id+'/'+action+"')).querySelector('button').disabled"));snapshot(name+'-before',True)
        cdp.js("[...document.forms].find(f=>f.action.endsWith('/holding/cases/"+case_id+'/'+action+"')).requestSubmit();true")
        text='Menunggu Approval' if action=='review' else 'Atribusi Disetujui';wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.body.innerText.includes('+json.dumps(text)+')');snapshot(name+'-saved',True)
    proof=php("$row=App\\Models\\ApSettlement::where('reconciliation_snapshot_id','"+fixture['ap_snapshot_id']+"')->sole();echo json_encode(['ap_hash'=>hash('sha256',json_encode($row->getRawOriginal(),JSON_THROW_ON_ERROR)),'ap_status'=>$row->status,'ap_open'=>$row->open_amount,'bank_allocated'=>App\\Models\\BankAllocation::where('bank_transaction_id','"+fixture['bank_transaction_id']+"')->sum('amount'),'links'=>App\\Models\\HoldingPaymentLink::where('bank_transaction_id','"+fixture['bank_transaction_id']+"')->count(),'claimed'=>app(App\\Services\\Reconciliation\\HoldingReconciliation::class)->bankClaimed('"+fixture['bank_transaction_id']+"')]);")
    check('link_does_not_reapply_ap_or_bank',proof['ap_hash']==fixture['ap_row_before_hash'] and proof['ap_status']=='settled_evidenced' and proof['ap_open']=='0.0000' and proof['bank_allocated']=='300000.0000' and proof['links']==1 and proof['claimed']=='150000.0000',proof)
    for width,height in [(1440,900),(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});snapshot('07-holding-'+str(width),True)
    stage='actual simultaneous Holding capacity approvals'
    import importlib.util
    spec=importlib.util.spec_from_file_location('qa_holding_race',ROOT/'scripts/qa-holding-concurrency.py');race_module=importlib.util.module_from_spec(spec);spec.loader.exec_module(race_module)
    race=race_module.run_race(php,fixture,APP,PHP,OUT);check('two_process_holding_capacity',race['passed'],race)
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
        cleaned=php("$ids="+json.dumps(actor_ids)+";$companies="+json.dumps(fixture['company_ids'])+";Illuminate\\Support\\Facades\\DB::transaction(function()use($ids,$companies){foreach($companies as $companyId){$c=App\\Models\\Company::findOrFail($companyId);if(!str_starts_with($c->company_code,'QAF_'))throw new RuntimeException('QA_SCOPE_REQUIRED');App\\Models\\BankAccount::where('company_id',$companyId)->update(['is_active'=>false]);App\\Models\\SapDataSource::where('company_id',$companyId)->update(['is_active'=>false]);$c->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.configuration_retired','company',$c->id,companyId:$c->id,after:['is_active'=>false]);} $all=array_values(array_unique(array_merge($ids,Illuminate\\Support\\Facades\\DB::table('user_company_access')->whereIn('company_id',$companies)->pluck('user_id')->all())));foreach($all as $id){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$id)->delete();Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$id)->delete();App\\Models\\User::findOrFail($id)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$id,$id,after:['is_active'=>false]);}});echo json_encode(true);")
    result = {'scope':'Phase08/Holding','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'qa_identity_retired':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','qa_identity_retired']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
