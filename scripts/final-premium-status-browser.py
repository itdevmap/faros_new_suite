"""Operational visual parity QA on guarded synthetic Testing schema; no ERP requests/sync."""
import ast
import base64
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import threading
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/final-premium/2026-11-18/master-status-gate-verified'
URL = 'http://127.0.0.1:8885'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes = [n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
exec(compile(ast.Module(body=nodes, type_ignores=[]), '<existing-qa-transport>', 'exec'), globals())

from final_premium_transport import stable_cdp
CDP=stable_cdp(CDP)


def check(name, passed, detail=None):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL'})


def wait(expression):
    for _ in range(400):
        if cdp.js(expression):
            return
        time.sleep(.025)
    raise RuntimeError('Readiness timeout at ' + stage)


def navigate(path):
    cdp.call('Page.navigate', {'url': URL + path})
    wait('!!document.querySelector("[data-global-source][data-mounted=true]") && document.readyState==="complete"')


def choose(choice):
    previous = cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
    cdp.js('(()=>{const f=document.querySelector("[data-global-source]"),e=f.elements.source_choice;e.value=' + json.dumps(choice) + ';e.dispatchEvent(new Event("change",{bubbles:true}));f.requestSubmit();return true})()')
    wait('!!document.querySelector("[data-global-source][data-mounted=true]") && document.readyState==="complete" && document.querySelector("[data-global-source]").dataset.sourceRevision!==' + json.dumps(previous) + ' && document.querySelector("[data-global-source] select[name=source_choice]").value===' + json.dumps(choice))


def snapshot(name):
    if not cdp.js('[...document.querySelectorAll("input[name=password],input[name=account_number]")].every(e=>e.value==="")'):
        raise RuntimeError('Refusing screenshot with private input.')
    cdp.js('window.scrollTo(0,0);true')
    cdp.js('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(document.querySelector(".v3-workspace").getBoundingClientRect().left))))')
    time.sleep(.2)
    raw = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})
    (OUT / (name + '.png')).write_bytes(base64.b64decode(raw['data']))
    SCREENS.append(name + '.png')
    layout = cdp.js('({viewport:innerWidth,document:document.documentElement.scrollWidth,overflow:[...document.querySelectorAll("body *")].map(e=>({tag:e.tagName,classes:e.className?.toString().slice(0,80),right:Math.round(e.getBoundingClientRect().right)})).filter(e=>e.right>innerWidth+1).slice(0,15)})')
    (OUT / (name + '-layout.json')).write_text(json.dumps(layout, indent=2), encoding='utf8')
    check('no_horizontal_overflow_' + name, layout['document'] <= layout['viewport'])
    geometry = cdp.js('(()=>{const w=document.querySelector(".v3-workspace"),s=document.querySelector(".v3-sidebar");return {workspace:w.getBoundingClientRect().left,sidebar:s.getBoundingClientRect().right,margin:getComputedStyle(w).marginLeft,main:document.querySelector(".v3-main").getBoundingClientRect().left,topbar:document.querySelector(".v3-topbar").getBoundingClientRect().left,viewport:innerWidth,parent:w.parentElement.className}})()')
    (OUT / (name + '-geometry.json')).write_text(json.dumps(geometry, indent=2), encoding='utf8')
    check('content_clear_of_sidebar_' + name, geometry['viewport'] <= 760 or min(geometry['workspace'], geometry['main'], geometry['topbar']) >= geometry['sidebar'] - 1)


def click(selector):
    cdp.js('document.querySelector('+json.dumps(selector)+').click();true')
def value(selector,text,event='change'):
    cdp.js('(()=>{const e=document.querySelector('+json.dumps(selector)+');e.value='+json.dumps(text)+';e.dispatchEvent(new Event('+json.dumps(event)+',{bubbles:true}));return true})()')

server = second_server = browser = cdp = identity = None
cleaned = False
failure = None
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
suffix = secrets.token_hex(5)
email = 'global-source-' + suffix + '@example.invalid'
password = secrets.token_hex(18) + 'Qa1!'
race_dir = Path(tempfile.mkdtemp(prefix='faros-global-session-race-'))
router = race_dir / 'router.php'
ready = race_dir / 'ready'
release = race_dir / 'release'
router.write_text('''<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path!=='/' && is_file($_SERVER['DOCUMENT_ROOT'].$path))return false;
require ''' + repr(str(APP / 'vendor/autoload.php').replace('\\', '/')) + ''';
$app=require ''' + repr(str(APP / 'bootstrap/app.php').replace('\\', '/')) + ''';
$app->make(Illuminate\\Contracts\\Http\\Kernel::class)->bootstrap();
App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
class GlobalSourceQaHold {
 public function handle($request,$next){
  $response=$next($request);
  if($request->header('X-QA-Hold')==='1'){
   file_put_contents(''' + repr(str(ready).replace('\\', '/')) + ''','ready');
   $end=microtime(true)+8;
   while(!is_file(''' + repr(str(release).replace('\\', '/')) + ''') && microtime(true)<$end){clearstatcache();usleep(10000);}
  }
  return $response;
 }
}
$app['router']->pushMiddlewareToGroup('web',GlobalSourceQaHold::class);
$app->handleRequest(Illuminate\\Http\\Request::capture());
''', encoding='utf8')
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8885)) == 0:
            raise RuntimeError('QA port occupied.')
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8886)) == 0:
            raise RuntimeError('QA race port occupied.')
    identity = php("App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());app(App\\Services\\SecurityCatalog::class)->install();$u=App\\Models\\User::create(['name'=>'Synthetic Global Source QA','email'=>" + json.dumps(email) + ",'password'=>" + json.dumps(password) + "]);foreach(['system_admin','finance_staff','accounting_staff','finance_accounting_manager'] as $code)Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code',$code)->value('id')]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['system_admin','finance_staff','accounting_staff','finance_accounting_manager']]);$role=App\\Models\\Role::create(['code'=>'GSV_" + suffix.upper() + "','label'=>'Synthetic global report viewer','is_active'=>true]);foreach(Illuminate\\Support\\Facades\\DB::table('permissions')->where('code','like','reports.%')->where('code','like','%.view')->pluck('id') as $p)Illuminate\\Support\\Facades\\DB::table('role_permissions')->insert(['role_id'=>$role->id,'permission_id'=>$p]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>$role->id]);$a=app(App\\Services\\SecurityAdministration::class);$c=$a->company($u,['company_code'=>'GS_" + suffix.upper() + "','company_name'=>'Synthetic global source QA']);$grantor=App\\Models\\User::create(['name'=>'Synthetic Global Grantor','email'=>'global-grantor_" + suffix + "@example.invalid','password'=>Illuminate\\Support\\Str::random(48)]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$grantor->id,'role_id'=>App\\Models\\Role::where('code','system_admin')->value('id')]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$grantor->id,after:['role_codes'=>['system_admin']]);$a->grantCompany($grantor,$u->id,$c->id,true,false);$sources=[];foreach(['A','B'] as $code)$sources[]=app(App\\Services\\Sap\\SapRegistry::class)->create($u,['company_id'=>$c->id,'environment'=>'Testing','company_db'=>'GS'.$code.'_" + suffix.upper() + "','base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-contract-only'])->id;echo json_encode(['user_id'=>$u->id,'grantor_id'=>$grantor->id,'role_id'=>$role->id,'company_id'=>$c->id,'sources'=>$sources]);")
    env = os.environ.copy()
    env['APP_ENV'] = 'testing'
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8885', '-t', str(APP / 'public'), str(router)], cwd=APP, env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    second_server = subprocess.Popen([PHP, '-S', '127.0.0.1:8886', '-t', str(APP / 'public'), str(router)], cwd=APP, env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:
            urllib.request.urlopen(URL + '/login', timeout=1)
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-global-source-chrome-'))
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except OSError:
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1672, 'height': 941, 'deviceScaleFactor': 1, 'mobile': False})
    stage = 'login and preview picker'
    cdp.call('Page.navigate', {'url': URL + '/login'})
    wait('!!document.querySelector("#email") && document.readyState==="complete"')
    cdp.js('document.querySelector("#email").value=' + json.dumps(email) + ';document.querySelector("#password").value=' + json.dumps(password) + ';document.querySelector("form").requestSubmit();true')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-global-source][data-mounted=true]")')
    stage='prepare isolated unmapped bank account'
    fixture=php("$u=App\\Models\\User::findOrFail("+str(identity['user_id'])+");$a=app(App\\Services\\Intake\\StatementIntake::class)->account($u,['company_id'=>"+str(identity['company_id'])+",'environment'=>'Testing','bank_code'=>'QA_BROWSER','account_number'=>'123456789012','currency_code'=>'IDR']);echo json_encode(['account_id'=>$a->id]);")
    cdp.js('document.querySelector("[data-global-source]").elements.context_company_id.value='+json.dumps(str(identity['company_id']))+';document.querySelector("[data-global-source]").elements.context_company_id.dispatchEvent(new Event("change",{bubbles:true}));true')
    choose('faros:Testing')
    stage='operational upload'
    navigate('/workspace/statements?tab=Upload%20Manual')
    wait('!!document.querySelector("#premium-shell[data-ready=true]")')
    snapshot('07-operational-upload-1672x941')
    check('no_synthetic_payload',cdp.js("!document.querySelector('#statement-preview-data') && document.body.innerText.includes('DATA OPERASIONAL FAROS')"))
    value('[data-ops-upload] select[name=bank_account_id]',str(fixture['account_id']))
    node=cdp.call('DOM.getDocument')['root']['nodeId'];fileNode=cdp.call('DOM.querySelector',{'nodeId':node,'selector':'[data-ops-upload] input[type=file]'})['nodeId']
    cdp.call('DOM.setFileInputFiles',{'nodeId':fileNode,'files':[str(APP/'tests/Fixtures/bank-documents/statements/statement-synthetic.csv')]})
    # Hold XHR at transport boundary to exercise truthful pending/single-flight before actual upload.
    cdp.js("window.__send=XMLHttpRequest.prototype.send;window.__uploadSends=0;XMLHttpRequest.prototype.send=function(...args){window.__uploadSends++;window.__releaseUpload=()=>window.__send.apply(this,args)};true")
    click('[data-ops-upload] button[type=submit]')
    check('upload_pending_disabled',cdp.js("document.querySelector('[data-ops-upload]').dataset.submitting==='true' && document.querySelector('[data-ops-upload] button').disabled && !document.querySelector('[data-upload-progress]').hidden"))
    cdp.js("document.querySelector('[data-ops-upload]').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));true")
    check('double_submission_prevented',cdp.js('window.__uploadSends===1'))
    snapshot('08-upload-pending')
    cdp.js('XMLHttpRequest.prototype.send=window.__send;window.__releaseUpload();true')
    wait('!!document.querySelector("[data-upload-feedback] a") && !document.querySelector("[data-ops-upload] button").disabled')
    check('upload_success_is_quarantine',cdp.js("document.querySelector('[data-upload-feedback]').innerText.includes('karantina')"))
    snapshot('09-upload-received')
    click('[data-ops-upload] button[type=submit]')
    wait('document.querySelector("[data-upload-feedback]").innerText.includes("sudah diterima sebelumnya")')
    check('duplicate_feedback',True)
    info=php("$i=App\\Models\\StatementImport::where('bank_account_id',"+str(fixture['account_id'])+")->sole();echo json_encode(['id'=>$i->id,'status'=>$i->status,'count'=>App\\Models\\StatementImport::where('bank_account_id',"+str(fixture['account_id'])+")->count()]);")
    check('one_persistent_import',info['count']==1 and info['status']=='quarantined',{'count':info['count'],'status':info['status']})
    cdp.js("XMLHttpRequest.prototype.send=function(){this.onerror(new Event('error'))};true")
    click('[data-ops-upload] button[type=submit]')
    wait('document.querySelector("[data-upload-feedback]").innerText.includes("Koneksi gagal")')
    check('transport_error_retry_enabled',not cdp.js("document.querySelector('[data-ops-upload] button').disabled"))
    snapshot('10-upload-network-error')
    cdp.js('XMLHttpRequest.prototype.send=window.__send;true')
    click('[data-ops-upload] button[type=submit]')
    wait('!!document.querySelector("[data-upload-feedback] a")')
    click('[data-upload-feedback] a')
    wait('new URL(location.href).searchParams.get("tab")==="Riwayat" && !!document.querySelector("#premium-shell[data-ready=true]")')
    check('history_has_uploaded_id',cdp.js('document.body.innerText.includes('+json.dumps(info['id'][:8])+')'))
    snapshot('11-import-history-pending')
    stage='inbox filter and document selection'
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements?mode=operational&tab=Email%20Inbox'})
    wait('!!document.querySelector("#premium-shell[data-ready=true]") && document.readyState==="complete"')
    check('three_panel_inbox',cdp.js('document.querySelector(".canonical-inbox-grid").children.length===3'))
    check('quarantined_file_not_previewed',cdp.js('!document.querySelector("[data-private-pdf-image]") && !!document.querySelector("[data-inbox-extraction]")'))
    value('.canonical-inbox-filter input[name=q]',info['id'][:8])
    cdp.js('document.querySelector(".canonical-inbox-filter").requestSubmit();true')
    wait('new URLSearchParams(location.search).get("q")==='+json.dumps(info['id'][:8])+' && document.readyState==="complete"')
    check('server_search_preserves_import',cdp.js('document.querySelector(".canonical-inbox-grid").innerText.includes('+json.dumps(info['id'][:8])+')'))
    value('.canonical-inbox-filter select[name=origin]','gmail')
    cdp.js('document.querySelector(".canonical-inbox-filter").requestSubmit();true')
    wait('new URLSearchParams(location.search).get("origin")==="gmail" && document.readyState==="complete"')
    check('filter_removes_private_selection',cdp.js('!document.querySelector(".canonical-attachment")'))
    wait('!!document.querySelector("#premium-shell[data-ready=true]")')
    click('[data-open-mailbox]')
    check('mailbox_control_opens_settings',cdp.js('document.querySelector("#mailbox-settings").open'))
    snapshot('13-inbox-filter-and-settings')
    for width in [1672,1366,390]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':width<760})
        cdp.call('Page.navigate',{'url':URL+'/workspace/statements?mode=operational&tab=Email%20Inbox'})
        wait('!!document.querySelector("#premium-shell[data-ready=true]") && document.readyState==="complete"')
        snapshot('14-inbox-'+str(width))
    stage='bank account status through native configuration form'
    navigate('/workspace/statements?tab=Upload%20Manual')
    wait('document.querySelector("#premium-shell").dataset.ready==="true"')
    selector='form[action$="/intake/accounts/'+str(fixture['account_id'])+'/active"]'
    for active,expected in [(False,'1'),(True,'0')]:
        cdp.js('setTimeout(()=>document.querySelector('+json.dumps(selector)+').requestSubmit(),0);true')
        time.sleep(.2)
        cdp.call('Page.handleJavaScriptDialog',{'accept':True})
        wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector('+json.dumps(selector+' input[name=is_active]')+')?.value==='+json.dumps(expected))
        check('native_bank_'+('activated' if active else 'deactivated'),php("echo json_encode(App\\Models\\BankAccount::findOrFail("+str(fixture['account_id'])+")->is_active);")==active)
    check('status_does_not_release_quarantine',php("echo json_encode(App\\Models\\StatementImport::where('bank_account_id',"+str(fixture['account_id'])+")->sole()->status==='quarantined');"))
    snapshot('15-master-status-returned-active')
    check('audit_valid',php("echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());"))

except Exception as error:
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    release.write_text('release')
    if cdp:
        check('no_javascript_errors', not ERRORS)
        check('browser_requests_local_only', all(u.startswith(URL + '/') or u == 'about:blank' or u.startswith('data:') for u in REQUESTS))
        check('no_sap_test_sync_or_financial_approval', not any('/sync' in u or '/approve' in u or '/reconcile' in u for u in REQUESTS))
        try:
            cdp.call('Browser.close')
        except Exception:
            pass
    if browser:
        try:
            browser.wait(timeout=10)
        except subprocess.TimeoutExpired:
            browser.terminate(); browser.wait(timeout=10)
    if server:
        server.terminate(); server.wait(timeout=10); log.close()
    if second_server:
        second_server.terminate(); second_server.wait(timeout=10)
    if identity:
        php("$count=App\\Models\\BankAccount::where('company_id',"+str(identity['company_id'])+")->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.bank_metadata_retired','company',"+str(identity['company_id'])+",after:['counts'=>['accounts'=>$count]]);echo json_encode(true);")
        cleaned = php("$u=App\\Models\\User::findOrFail(" + str(identity['user_id']) + ");$company=" + str(identity['company_id']) + ";foreach(App\\Models\\SapDataSource::where('company_id',$company)->get() as $s)app(App\\Services\\Sap\\SapRegistry::class)->active($u,$s->id,false);app(App\\Services\\SecurityAdministration::class)->companyActive($u,$company,false);Illuminate\\Support\\Facades\\DB::transaction(function()use($u){Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);App\\Models\\Role::whereKey(" + str(identity['role_id']) + ")->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});$grantor=App\\Models\\User::findOrFail(" + str(identity['grantor_id']) + ");Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$grantor->id)->delete();$grantor->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$grantor->id,$grantor->id,after:['is_active'=>false]);echo json_encode(!$u->fresh()->is_active && !$grantor->fresh()->is_active && app(App\\Services\\AuditTrailService::class)->verify());")
    for file in race_dir.iterdir(): file.unlink()
    race_dir.rmdir()
    result = {'scope': 'Dashboard structural parity and management details; isolated synthetic Testing identities; no ERP or finance sync', 'checks': CHECKS, 'summary': {s: sum(c['status'] == s for c in CHECKS) for s in ['PASS', 'FAIL']}, 'screenshots': SCREENS, 'failure': failure, 'qa_retired_and_audit_valid': cleaned, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None) and (not second_server or second_server.poll() is not None))}
    (OUT / 'browser-results.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf8')
    print(json.dumps({k: result[k] for k in ['summary', 'failure', 'qa_retired_and_audit_valid', 'processes_stopped']}))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
