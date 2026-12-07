"""Bank GL end-to-end QA: isolated Testing DB and explicit fake SAP HTTP contract."""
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
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/final-premium/2026-11-18/master-bank-workflow'
URL = 'http://127.0.0.1:8884'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
definitions = [n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
exec(compile(ast.Module(body=definitions, type_ignores=[]), '<existing-qa-transport>', 'exec'), globals())


def check(name, passed):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL'})


def wait(expression):
    for _ in range(320):
        if cdp.js(expression):
            return
        time.sleep(.025)
    raise RuntimeError('Readiness timeout at ' + stage)


def value(name, content, event='change'):
    selector = '[data-bank-account-form] [name=' + name + ']'
    cdp.js('(()=>{const e=document.querySelector(' + json.dumps(selector) + ');e.value=' + json.dumps(content) + ';e.dispatchEvent(new Event(' + json.dumps(event) + ',{bubbles:true}));return true})()')


def snapshot(name):
    if not cdp.js('[...document.querySelectorAll("input[name=account_number],input[name=password]")].every(e=>e.value==="")'):
        raise RuntimeError('Refusing screenshot with private input.')
    cdp.js('document.querySelector("[data-bank-registration]")?.scrollIntoView({block:"start"});true')
    time.sleep(.2)
    raw = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': True})
    (OUT / (name + '.png')).write_bytes(base64.b64decode(raw['data']))
    SCREENS.append(name + '.png')
    layout = cdp.js('({viewport:innerWidth,document:document.documentElement.scrollWidth,overflow:[...document.querySelectorAll("body *")].map(e=>({tag:e.tagName,classes:e.className?.toString().slice(0,100),right:Math.round(e.getBoundingClientRect().right),left:Math.round(e.getBoundingClientRect().left)})).filter(e=>e.right>innerWidth+1).slice(0,20)})')
    (OUT / (name + '-layout.json')).write_text(json.dumps(layout, indent=2), encoding='utf8')
    check('no_horizontal_overflow_' + name, layout['document'] <= layout['viewport'])


server = browser = cdp = identity = None
failure = None
cleaned = False
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
suffix = secrets.token_hex(5)
email = 'bank-gl-' + suffix + '@example.invalid'
password = secrets.token_hex(18) + 'Qa1!'
router_dir = Path(tempfile.mkdtemp(prefix='faros-bank-gl-router-'))
router = router_dir / 'router.php'
# This temporary router is never installed in the application or user server.
router.write_text('''<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path!=='/' && is_file($_SERVER['DOCUMENT_ROOT'].$path))return false;
require ''' + repr(str(APP / 'vendor/autoload.php').replace('\\', '/')) + ''';
$app=require ''' + repr(str(APP / 'bootstrap/app.php').replace('\\', '/')) + ''';
$app->make(Illuminate\\Contracts\\Http\\Kernel::class)->bootstrap();
App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
config(['sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);
Illuminate\\Support\\Facades\\Http::preventStrayRequests();
Illuminate\\Support\\Facades\\Http::fake(function($request){
 $path=basename(parse_url($request->url(),PHP_URL_PATH));
 if($path==='Login')return Illuminate\\Support\\Facades\\Http::response(['SessionId'=>'synthetic-bank-gl-browser-session']);
 if($path==='Logout')return Illuminate\\Support\\Facades\\Http::response('',204);
 if($path!=='ChartOfAccounts'||$request->method()!=='GET')throw new RuntimeException('QA unexpected SAP resource');
 usleep(200000);
 $rows=[['Code'=>'_SYS_QA_BANK','FormatCode'=>'110101','Name'=>'Synthetic Bank One','AcctCurrency'=>'IDR'],['Code'=>'_SYS_QA_USD','FormatCode'=>'110102','Name'=>'Synthetic Bank USD','AcctCurrency'=>'USD']];
 parse_str(parse_url($request->url(),PHP_URL_QUERY)??'',$q);
 if(preg_match("/Code eq '([A-Za-z0-9_.-]+)'/",$q['$filter']??'',$m))$rows=array_values(array_filter($rows,fn($r)=>$r['Code']===$m[1]));
 foreach($rows as &$row)$row+=['ActiveAccount'=>'tYES','CashAccount'=>'tYES','FrozenFor'=>'tNO'];
 return Illuminate\\Support\\Facades\\Http::response(['value'=>$rows]);
});
$app->handleRequest(Illuminate\\Http\\Request::capture());
''', encoding='utf8')
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8884)) == 0:
            raise RuntimeError('QA port occupied.')
    identity = php("App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());app(App\\Services\\SecurityCatalog::class)->install();$u=App\\Models\\User::create(['name'=>'Synthetic Bank GL QA','email'=>" + json.dumps(email) + ",'password'=>" + json.dumps(password) + "]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','system_admin')->value('id')]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['system_admin']]);$c=app(App\\Services\\SecurityAdministration::class)->company($u,['company_code'=>'QAGL_" + suffix.upper() + "','company_name'=>'Synthetic Bank GL QA']);$s=app(App\\Services\\Sap\\SapRegistry::class)->create($u,['company_id'=>$c->id,'environment'=>'Testing','company_db'=>'QAGL_" + suffix.upper() + "','base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-contract-only']);echo json_encode(['user_id'=>$u->id,'company_id'=>$c->id,'source_id'=>$s->id]);")
    env = os.environ.copy()
    env['APP_ENV'] = 'testing'
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8884', '-t', str(APP / 'public'), str(router)], cwd=APP, env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:
            urllib.request.urlopen(URL + '/login', timeout=1)
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-bank-gl-chrome-'))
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
    stage = 'login'
    cdp.call('Page.navigate', {'url': URL + '/login'})
    wait('!!document.querySelector("#email") && document.readyState==="complete"')
    cdp.js('document.querySelector("#email").value=' + json.dumps(email) + ';document.querySelector("#password").value=' + json.dumps(password) + ';document.querySelector("form").requestSubmit();true')
    wait('location.pathname==="/dashboard" && document.readyState==="complete"')
    stage = 'catalog loading'
    cdp.call('Page.navigate', {'url': URL + '/workspace/statements?mode=operational&tab=Upload%20Manual&company_id=' + str(identity['company_id'])})
    wait('!!document.querySelector("[data-bank-account-form]") && document.querySelector("[data-control-v3]").dataset.ready==="true"')
    cdp.js('document.querySelector("[data-bank-registration]").open=true;true')
    value('company_id', str(identity['company_id']))
    check('loading_state', cdp.js('document.querySelector("[data-gl-status]").textContent.includes("Memuat") && document.querySelector("[data-bank-save]").disabled'))
    wait('document.querySelector("[data-bank-gl]").options.length===2 && !document.querySelector("[data-bank-gl]").disabled')
    check('source_scoped_automatically', cdp.js('document.querySelector("[name=sap_data_source_id]").value===' + json.dumps(str(identity['source_id']))))
    check('code_and_name_from_sap', cdp.js('document.querySelector("[data-bank-gl]").options[1].value==="_SYS_QA_BANK" && document.querySelector("[data-bank-gl]").options[1].text.includes("110101") && document.querySelector("[data-bank-gl]").options[1].text.includes("Synthetic Bank One")'))
    check('gl_is_select_only', cdp.js('document.querySelector("[name=gl_account]").tagName==="SELECT"'))
    snapshot('01-sap-bank-gl-loaded')
    stage = 'currency and empty state'
    value('gl_account', '_SYS_QA_BANK')
    value('currency_code', 'USD')
    check('currency_change_clears_selection', cdp.js('document.querySelector("[data-bank-gl]").value==="" && document.querySelector("[data-bank-save]").disabled'))
    wait('document.querySelector("[data-bank-gl]").options.length===2 && document.querySelector("[data-bank-gl]").options[1].value==="_SYS_QA_USD"')
    check('currency_filter', True)
    value('currency_code', 'JPY')
    wait('document.querySelector("[data-gl-status]").textContent.includes("Tidak ada Bank GL")')
    check('empty_state_disables_save', cdp.js('document.querySelector("[data-bank-gl]").disabled && document.querySelector("[data-bank-save]").disabled'))
    snapshot('02-no-matching-currency')
    stage = 'failure retry'
    cdp.call('Network.setBlockedURLs', {'urls': ['*intake/sap-bank-gl*']})
    value('currency_code', 'IDR')
    wait('document.querySelector("[data-gl-status]").textContent.includes("Koneksi gagal")')
    check('network_failure_disables_save', cdp.js('document.querySelector("[data-bank-save]").disabled'))
    cdp.call('Network.setBlockedURLs', {'urls': []})
    cdp.js('document.querySelector("[data-gl-reload]").click();true')
    wait('document.querySelector("[data-bank-gl]").options.length===2 && !document.querySelector("[data-bank-gl]").disabled')
    check('retry_recovers', True)
    cdp.js('(()=>{const e=document.querySelector("[data-gl-search]");e.value="absent";e.dispatchEvent(new Event("input"));return true})()')
    check('search_filters_choices', cdp.js('document.querySelector("[data-bank-gl]").options.length===1'))
    cdp.js('(()=>{const e=document.querySelector("[data-gl-search]");e.value="Bank One";e.dispatchEvent(new Event("input"));return true})()')
    check('search_restores_choice', cdp.js('document.querySelector("[data-bank-gl]").options.length===2'))
    for width in [1024, 390]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 941 if width == 1024 else 844, 'deviceScaleFactor': 1, 'mobile': width < 760})
        snapshot('03-bank-gl-' + str(width))
    stage = 'save verified internal code'
    value('gl_account', '_SYS_QA_BANK')
    value('bank_code', 'QAGL')
    value('account_number', 'QA0000123456')
    cdp.js('document.querySelector("[data-bank-account-form]").requestSubmit();true')
    wait('!!document.querySelector("[role=status]") && document.body.innerText.includes("Perubahan tersimpan") && document.readyState==="complete"')
    saved = php("$a=App\\Models\\BankAccount::where('company_id'," + str(identity['company_id']) + ")->sole();echo json_encode(['internal_code_ok'=>$a->gl_account==='_SYS_QA_BANK','source_ok'=>$a->sap_data_source_id===" + str(identity['source_id']) + ",'encrypted'=>!str_contains($a->getRawOriginal('account_number'),'QA0000123456'),'audit_valid'=>app(App\\Services\\AuditTrailService::class)->verify()]);")
    for key, passed in saved.items():
        check('saved_' + key, passed)
    check('account_number_not_returned', cdp.js('!document.documentElement.outerHTML.includes("QA0000123456")'))
    cdp.call('Page.navigate', {'url': URL + '/workspace/statements?mode=operational&tab=Upload%20Manual&company_id=' + str(identity['company_id'])})
    wait('!!document.querySelector("[data-bank-account-form]") && document.readyState==="complete"')
    snapshot('04-verified-bank-account-saved')
except Exception as error:
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_javascript_errors', not ERRORS)
        check('browser_requests_local_only', all(u.startswith(URL + '/') or u == 'about:blank' or u.startswith('data:') for u in REQUESTS))
        check('no_business_sync_or_approval', not any('/sync' in u or '/approve' in u or '/reconcile' in u for u in REQUESTS))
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
    if identity:
        cleaned = php("$u=App\\Models\\User::findOrFail(" + str(identity['user_id']) + ");$company=" + str(identity['company_id']) + ";Illuminate\\Support\\Facades\\DB::transaction(function()use($u,$company){$count=App\\Models\\BankAccount::where('company_id',$company)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.bank_accounts_retired','company',$company,$u->id,$company,after:['is_active'=>false,'counts'=>['accounts'=>$count]]);foreach(App\\Models\\SapDataSource::where('company_id',$company)->get() as $s)app(App\\Services\\Sap\\SapRegistry::class)->active($u,$s->id,false);app(App\\Services\\SecurityAdministration::class)->companyActive($u,$company,false);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});echo json_encode(!$u->fresh()->is_active && app(App\\Services\\AuditTrailService::class)->verify());")
    router.unlink(missing_ok=True)
    router_dir.rmdir()
    result = {'scope': 'Bank GL frontend, isolated synthetic Testing; SAP HTTP explicitly faked in temporary QA router', 'checks': CHECKS, 'summary': {s: sum(c['status'] == s for c in CHECKS) for s in ['PASS', 'FAIL']}, 'screenshots': SCREENS, 'failure': failure, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)), 'qa_retired_and_audit_valid': cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf8')
    print(json.dumps({k: result[k] for k in ['summary', 'failure', 'processes_stopped', 'qa_retired_and_audit_valid']}))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
