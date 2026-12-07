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
OUT = ROOT / 'docs/evidence/phase-08/2026-11-17/browser/ap' / MODE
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
    fixture=php("$fixture=require '../scripts/qa-finance-fixture.php';echo json_encode($fixture->seed("+json.dumps(password)+",'ap'));")
    email=fixture['actors']['admin']['email'];created=True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
    env['FAROS_SAP_LOCAL_CURRENCIES_JSON']=json.dumps({str(fixture['source_id']):'IDR'})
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

    snapshot('01-dashboard-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements'})
    wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && document.querySelector("[data-st-page-image]").naturalWidth>0')
    snapshot('02-statements-preserved-1672x941')
    for module,ready,index in [('bank','bank','03'),('ar','ar','04'),('ap','ap','05'),('working-capital','wc','06')]:
        cdp.call('Page.navigate',{'url':URL+'/workspace/'+module});wait('!!document.querySelector("[data-'+ready+'-v3][data-ready=true]")');snapshot(index+'-'+ready+'-preserved-1672x941')
    def login(actor):
        cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true")
        wait('location.pathname==="/login" && !!document.querySelector("#email")')
        value('#email',fixture['actors'][actor]['email'],'input');value('#password',password,'input');cdp.js("document.querySelector('form').requestSubmit();true");wait('location.pathname==="/dashboard" && !!document.querySelector("[data-dashboard-v3][data-ready=true]")')

    stage='maker AR workspace'
    login('maker')
    doc_url=URL+'/workspace/ap?'+urllib.parse.urlencode({'mode':'operational','environment':'Testing','source_id':fixture['source_id'],'snapshot_id':fixture['sap_snapshot_id'],'cutoff':'2026-11-02','currency':'IDR','control_account':'AP_GL'})
    cdp.call('Page.navigate',{'url':doc_url});wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
    check('source_evidence_no_preview',cdp.js("!document.querySelector('#ap-preview-data') && document.body.innerText.includes('SKENARIO SINTETIS TESTING') && document.body.innerText.includes('Lunas dari bukti tersedia')"))
    check('bp_filter_uses_hash',cdp.js("[...document.querySelector('select[name=card_hash]').options].filter(o=>o.value).every(o=>/^[a-f0-9]{64}$/.test(o.value))"))
    snapshot('07-ar-operational-1672x941')
    for tab,name in [('Outgoing Payment','08-incoming-applications'),('Credit Memo','09-credit-empty'),('Aging & AP-to-GL','10-asof-aging-gl'),('Alokasi','11-allocation-evidence')]:
        cdp.call('Page.navigate',{'url':doc_url+'&tab='+urllib.parse.quote(tab)});wait('!!document.querySelector("[data-operations-v3][data-ready=true]")');snapshot(name)
        if tab.startswith('Aging'):check('known_historical_ar_gl_balanced',cdp.js("document.body.innerText.includes('Seimbang pada cakupan bukti')"))
    def approve_review(prefix,expected):
        cdp.js("[...document.forms].find(f=>f.action.endsWith('/documents/ap/cases')).requestSubmit();true")
        wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && new URL(location.href).searchParams.has("case_id")')
        case_id=cdp.js('new URL(location.href).searchParams.get("case_id")');case_url=cdp.js('location.href')
        snapshot(prefix+'-draft')
        cdp.js("[...document.forms].find(f=>f.action.endsWith('/"+case_id+"/submit')).requestSubmit();true")
        wait("!!document.querySelector('[data-operations-v3][data-ready=true]') && document.body.innerText.includes('Menunggu Review')")
        for actor,action in [('reviewer','review'),('approver','approve')]:
            login(actor);cdp.call('Page.navigate',{'url':case_url});wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
            check(prefix+'_'+action+'_independent',cdp.js("![...document.forms].find(f=>f.action.endsWith('/"+case_id+'/'+action+"')).querySelector('button').disabled"))
            cdp.js("[...document.forms].find(f=>f.action.endsWith('/"+case_id+'/'+action+"')).requestSubmit();true")
            text='Menunggu Approval' if action=='review' else 'Review Disetujui'
            wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.body.innerText.includes('+json.dumps(text)+')');snapshot(prefix+'-'+action+'-saved',True)
        result=php("$s=App\\Models\\ReconciliationSnapshot::where('reconciliation_case_id','"+case_id+"')->sole();$r=App\\Models\\ApSettlement::where('reconciliation_snapshot_id',$s->id)->sole();echo json_encode(['status'=>$r->status,'open_amount'=>$r->open_amount,'snapshots'=>App\\Models\\ReconciliationSnapshot::where('reconciliation_case_id','"+case_id+"')->count()]);")
        check(prefix+'_actual_immutable_ar_result',result['status']==expected and result['snapshots']==1 and result['open_amount']==('0.0000' if expected=='settled_evidenced' else None),result)
        return case_url
    stage='independent AR approval'
    case_url=approve_review('12-full-evidence','settled_evidenced')
    stage='new source snapshot partial evidence remains unknown'
    ids={'company_id':fixture['company_id'],'source_id':fixture['source_id'],'admin_id':fixture['actors']['admin']['id'],'reviewer_id':fixture['actors']['reviewer']['id'],'snapshot_id':fixture['sap_snapshot_id']}
    partial=php("$fixture=require '../scripts/qa-finance-fixture.php';echo json_encode($fixture->partialApSnapshot("+json.dumps(ids).replace('{','[').replace('}',']').replace(':','=>')+"));")
    login('maker');partial_url=doc_url.replace(fixture['sap_snapshot_id'],partial)
    cdp.call('Page.navigate',{'url':partial_url});wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
    check('partial_outstanding_not_zero',cdp.js("document.body.innerText.includes('Bukti parsial') && document.body.innerText.includes('Belum tersedia') && document.body.innerText.includes('200000.0000')"))
    snapshot('13-partial-source-needs-evidence')
    case_url=approve_review('14-partial-review','partial_evidence')
    check('approved_review_does_not_create_settlement',cdp.js("document.body.innerText.includes('Bukti parsial') && document.body.innerText.includes('Perlu bukti tambahan') && document.body.innerText.includes('Review Disetujui')"))
    for width,height in [(1440,900),(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});snapshot('15-ar-'+str(width),True)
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
        cleaned=php("$ids="+json.dumps(actor_ids)+";$company=App\\Models\\Company::findOrFail("+str(fixture['company_id'])+");if(!str_starts_with($company->company_code,'QAF_'))exit(1);$ids=array_values(array_unique(array_merge($ids,Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('company_id',$company->id)->pluck('user_id')->all())));Illuminate\\Support\\Facades\\DB::transaction(function()use($ids,$company){App\\Models\\BankAccount::where('company_id',$company->id)->update(['is_active'=>false]);App\\Models\\SapDataSource::where('company_id',$company->id)->update(['is_active'=>false]);$company->update(['is_active'=>false]);foreach($ids as $id){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$id)->delete();Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$id)->delete();App\\Models\\User::findOrFail($id)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$id,$id,after:['is_active'=>false]);}app(App\\Services\\AuditTrailService::class)->append('qa','qa.configuration_retired','company',$company->id,companyId:$company->id,after:['is_active'=>false]);});echo json_encode(true);")
    result = {'scope':'Phase08/AP','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'qa_identity_retired':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','qa_identity_retired']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
