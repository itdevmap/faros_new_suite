"""Global source UI QA on guarded synthetic Testing schema; no ERP requests/sync."""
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
OUT = ROOT / 'docs/evidence/global-source/2026-11-17/browser'
URL = 'http://127.0.0.1:8885'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes = [n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
exec(compile(ast.Module(body=nodes, type_ignores=[]), '<existing-qa-transport>', 'exec'), globals())


def check(name, passed):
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
    check('picker_enabled_on_simulation', cdp.js('!document.querySelector("[data-global-source] select[name=source_choice]").disabled'))
    snapshot('01-simulation-global-picker')
    stage = 'switch to SAP A'
    choose('sap:' + str(identity['sources'][0]))
    wait('location.pathname==="/context" && !!document.querySelector("[data-global-source-overview]")')
    check('real_source_selected_globally', cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][0]))))
    check('no_snapshot_not_simulated', cdp.js('document.body.innerText.includes("Belum ada snapshot data bisnis")'))
    old_revision = cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
    snapshot('02-sap-source-no-snapshot')
    stage = 'two-server same-session response race'
    cookie = '; '.join(c['name'] + '=' + c['value'] for c in cdp.call('Network.getCookies', {'urls': [URL]})['cookies'])
    csrf = cdp.js('document.querySelector("meta[name=csrf-token]").content')
    race_status = {}
    def request_old():
        try:
            request = urllib.request.Request(URL + '/workspace/statements', headers={'Cookie': cookie, 'X-QA-Hold': '1'})
            with urllib.request.urlopen(request, timeout=20) as response: race_status['old'] = response.status
        except Exception: race_status['old'] = 'failed'
    def request_change():
        try:
            body = urllib.parse.urlencode({'_token': csrf, 'source_choice': 'sap:' + str(identity['sources'][1])}).encode()
            request = urllib.request.Request('http://127.0.0.1:8886/context/source', data=body, headers={'Cookie': cookie, 'Content-Type': 'application/x-www-form-urlencoded'})
            with urllib.request.urlopen(request, timeout=20) as response: race_status['switch'] = response.status
        except Exception: race_status['switch'] = 'failed'
    old_thread = threading.Thread(target=request_old)
    old_thread.start()
    for _ in range(500):
        if ready.exists(): break
        time.sleep(.01)
    check('old_response_held_before_session_save', ready.exists())
    switch_thread = threading.Thread(target=request_change)
    switch_thread.start()
    time.sleep(.25)
    check('source_switch_waits_for_inflight_session', switch_thread.is_alive() and 'switch' not in race_status)
    release.write_text('release')
    old_thread.join(timeout=20); switch_thread.join(timeout=20)
    check('both_parallel_requests_finish', race_status == {'old': 200, 'switch': 200})
    navigate('/context')
    check('older_response_cannot_restore_previous_source', cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][1]))))
    choose('sap:' + str(identity['sources'][0]))
    old_revision = cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
    stage = 'all module navigation'
    for module in ['statements', 'bank', 'ar', 'ap', 'working-capital', 'sap', 'administration']:
        navigate('/workspace/' + module)
        check('global_source_persists_' + module, cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][0]))))
        if module in ['statements', 'bank', 'ar', 'ap', 'working-capital']:
            check('operational_' + module, cdp.js('!!document.querySelector("[data-operations-v3]")'))
    navigate('/reports?kind=working_capital')
    check('global_source_persists_reports', cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][0]))))
    stage = 'switch source and reject old tab'
    choose('sap:' + str(identity['sources'][1]))
    wait('location.pathname==="/context" && document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][1])))
    diagnostic = cdp.call('Runtime.evaluate', {'expression': 'fetch("/intake/accounts",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({_token:document.querySelector("meta[name=csrf-token]").content,_source_revision:' + json.dumps(old_revision) + '})}).then(r=>r.status)', 'returnByValue': True, 'awaitPromise': True})
    if 'exceptionDetails' in diagnostic:
        detail = diagnostic['exceptionDetails'].get('exception', {}).get('description', '')
        failure = {'stage': stage, 'safe_js_error_markers': [word for word in ['TypeError', 'ReferenceError', 'SyntaxError', 'null', 'fetch', 'already been declared', 'Failed to fetch'] if word in detail]}
        raise RuntimeError('QA stale-tab evaluation failed; safe markers recorded.')
    status = diagnostic.get('result', {}).get('value')
    check('old_tab_revision_rejected', status == 409)
    navigate('/workspace/statements?tab=Upload%20Manual')
    check('registration_follows_global_company', cdp.js('document.querySelector("[data-bank-account-form] [name=company_id]").value===' + json.dumps(str(identity['company_id']))))
    check('registration_namespace_readonly', cdp.js('document.querySelector("[data-bank-account-form] [name=company_id]").inert'))
    check('collapsed_registration_does_not_query_sap', not any('/intake/sap-bank-gl' in u for u in REQUESTS))
    for width in [1024, 390]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 941 if width == 1024 else 844, 'deviceScaleFactor': 1, 'mobile': width < 760})
        snapshot('03-global-source-' + str(width))
    stage = 'return to simulation'
    choose('preview')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-global-source][data-mounted=true]")')
    check('simulation_clears_source', cdp.js('document.querySelector("[data-global-source]").dataset.sourceId==="" && document.querySelector("[data-global-source]").dataset.sourceMode==="preview"'))
    snapshot('04-return-to-simulation')
    stage = 'deactivation requires reselection'
    choose('sap:' + str(identity['sources'][0]))
    php("$u=App\\Models\\User::findOrFail(" + str(identity['user_id']) + ");app(App\\Services\\Sap\\SapRegistry::class)->active($u," + str(identity['sources'][0]) + ",false);echo json_encode(true);")
    navigate('/workspace/bank')
    check('stale_source_does_not_fall_back_to_simulation', cdp.js('location.pathname==="/context" && document.body.innerText.includes("Sumber atau hak akses berubah")'))
    check('invalid_picker_has_no_implied_simulation', cdp.js('document.querySelector("[data-global-source] [name=source_choice]").value==="" && document.querySelector("[data-global-source]").dataset.sourceMode===""'))
    snapshot('05-source-invalidated')
    choose('sap:' + str(identity['sources'][1]))
    navigate('/workspace/bank')
    check('explicit_reselection_recovers', cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][1]))))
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
        cleaned = php("$u=App\\Models\\User::findOrFail(" + str(identity['user_id']) + ");$company=" + str(identity['company_id']) + ";foreach(App\\Models\\SapDataSource::where('company_id',$company)->get() as $s)app(App\\Services\\Sap\\SapRegistry::class)->active($u,$s->id,false);app(App\\Services\\SecurityAdministration::class)->companyActive($u,$company,false);Illuminate\\Support\\Facades\\DB::transaction(function()use($u){Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);App\\Models\\Role::whereKey(" + str(identity['role_id']) + ")->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});$grantor=App\\Models\\User::findOrFail(" + str(identity['grantor_id']) + ");Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$grantor->id)->delete();$grantor->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$grantor->id,$grantor->id,after:['is_active'=>false]);echo json_encode(!$u->fresh()->is_active && !$grantor->fresh()->is_active && app(App\\Services\\AuditTrailService::class)->verify());")
    for file in race_dir.iterdir(): file.unlink()
    race_dir.rmdir()
    result = {'scope': 'Global source context; isolated synthetic Testing masters, two-server same-session race; no ERP or finance sync', 'checks': CHECKS, 'summary': {s: sum(c['status'] == s for c in CHECKS) for s in ['PASS', 'FAIL']}, 'screenshots': SCREENS, 'failure': failure, 'qa_retired_and_audit_valid': cleaned, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None) and (not second_server or second_server.poll() is not None))}
    (OUT / 'browser-results.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf8')
    print(json.dumps({k: result[k] for k in ['summary', 'failure', 'qa_retired_and_audit_valid', 'processes_stopped']}))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
