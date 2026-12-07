"""SAP frontend credential QA. Isolated existing MySQL testing schema; no SAP calls."""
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
OUT = ROOT / 'docs/evidence/final-premium/2026-11-18/sap-credentials'
URL = 'http://127.0.0.1:8883'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
definitions = [n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
exec(compile(ast.Module(body=definitions, type_ignores=[]), '<existing-qa-transport>', 'exec'), globals())


def check(name, passed):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL'})


def wait(expression):
    for _ in range(240):
        try:
            if cdp.js(expression):
                return
        except RuntimeError:
            pass
        time.sleep(.025)
    raise RuntimeError('Readiness timeout at ' + stage)


def value(selector, content):
    cdp.js('(()=>{let e=document.querySelector(' + json.dumps(selector) + ');e.value=' + json.dumps(content) + ';e.dispatchEvent(new Event("input",{bubbles:true}));return true})()')


def open_registration():
    cdp.js('document.querySelector("[data-sap-register]").closest("details")?.setAttribute("open","");true')


def snapshot(name):
    # Never retain a screenshot while a credential field contains input.
    if not cdp.js('[...document.querySelectorAll("input[name=username],input[name=password]")].every(e=>e.value==="")'):
        raise RuntimeError('Refusing a screenshot containing credential input.')
    cdp.js('window.scrollTo(0,0);document.fonts.ready.then(()=>new Promise(r=>setTimeout(r,180))).then(()=>true)')
    full = cdp.js('innerWidth<=760')
    check('sidebar_does_not_cover_form_' + name, cdp.js('innerWidth<=760 || document.querySelector(".v3-workspace").getBoundingClientRect().left>=document.querySelector(".v3-sidebar").getBoundingClientRect().right-1'))
    cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': full})
    raw = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': full})
    (OUT / (name + '.png')).write_bytes(base64.b64decode(raw['data']))
    check('no_horizontal_overflow_' + name, cdp.js('document.documentElement.scrollWidth<=innerWidth'))
    SCREENS.append(name + '.png')


def no_returned_secrets():
    return cdp.js('!'+json.dumps([sap_user, sap_password, replacement_password])+'.some(v=>document.documentElement.outerHTML.includes(v)) && [...document.querySelectorAll("input[name=username],input[name=password]")].every(e=>e.value==="")')


server = browser = cdp = None
identity = None
failure = None
cleaned = False
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
suffix = secrets.token_hex(5)
email = 'sap-web-' + suffix + '@example.invalid'
login_password = secrets.token_hex(18) + 'Qa1!'
sap_user = 'synthetic-' + secrets.token_hex(9)
sap_password = '  ' + secrets.token_hex(24) + '  '
replacement_password = secrets.token_hex(24)
company_db = 'WEBUI_' + suffix.upper()
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8883)) == 0:
            raise RuntimeError('QA port occupied.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    identity = php("App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());app(App\\Services\\SecurityCatalog::class)->install();$u=App\\Models\\User::create(['name'=>'SAP Web QA','email'=>"+json.dumps(email)+",'password'=>"+json.dumps(login_password)+"]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','system_admin')->value('id')]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['system_admin']]);$c=app(App\\Services\\SecurityAdministration::class)->company($u,['company_code'=>'WEBQ_"+suffix.upper()+"','company_name'=>'Synthetic SAP web QA']);echo json_encode(['user_id'=>$u->id,'company_id'=>$c->id]);")
    env = os.environ.copy()
    env.update({'APP_ENV': 'testing', 'APP_URL': URL, 'FAROS_SAP_ENDPOINTS_JSON': '{"erp.example.invalid:50000":["192.0.2.10"]}'})
    log = open(OUT / 'server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8883', '-t', '.', str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP/'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:
            urllib.request.urlopen(URL+'/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    profile = Path(tempfile.mkdtemp(prefix='faros-sap-web-chrome-'))
    browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir='+str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:
            port = (profile/'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)
    cdp.call('Emulation.setDeviceMetricsOverride', {'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.call('Page.navigate', {'url':URL+'/login'})
    wait('!!document.querySelector("#email") && document.readyState==="complete"')
    value('#email', email)
    value('#password', login_password)
    cdp.js('document.querySelector("form").requestSubmit();true')
    wait('location.pathname==="/dashboard" && document.readyState==="complete"')
    stage = 'registration form'
    cdp.call('Page.navigate', {'url':URL+'/workspace/sap'})
    wait('!!document.querySelector("#premium-shell[data-ready=true]")')
    open_registration()
    check('username_and_password_fields', cdp.js('document.querySelector("[data-sap-register] input[name=username]").required && document.querySelector("[data-sap-register] input[name=password]").type==="password"'))
    check('secret_reference_automatic', cdp.js('!document.querySelector("input[name=credential_reference]")'))
    snapshot('01-registration-desktop')
    value('[data-sap-register] [name=company_id]', str(identity['company_id']))
    value('[data-sap-register] [name=company_db]', 'invalid db')
    value('[data-sap-register] [name=base_url]', 'https://erp.example.invalid:50000/b1s/v2')
    value('[data-sap-register] [name=username]', sap_user)
    value('[data-sap-register] [name=password]', sap_password)
    cdp.js('let f=document.querySelector("[data-sap-register]");f.noValidate=true;f.requestSubmit();true')
    stage = 'server validation'
    wait('!!document.querySelector("[role=alert]") && document.readyState==="complete"')
    check('validation_does_not_return_secrets', no_returned_secrets())
    open_registration()
    snapshot('02-validation-desktop')
    value('[data-sap-register] [name=company_id]', str(identity['company_id']))
    value('[data-sap-register] [name=company_db]', company_db)
    value('[data-sap-register] [name=base_url]', 'https://erp.example.invalid:50000/b1s/v2')
    value('[data-sap-register] [name=username]', sap_user)
    value('[data-sap-register] [name=password]', sap_password)
    cdp.js('document.querySelector("[data-sap-register]").requestSubmit();true')
    stage = 'registration saved'
    wait('!!document.querySelector("[role=status]") && document.body.innerText.includes("Source dan kredensial tersimpan") && document.readyState==="complete"')
    check('saved_credentials_not_returned', no_returned_secrets())
    stored = php("$s=App\\Models\\SapDataSource::where('company_db','"+company_db+"')->sole();$raw=Illuminate\\Support\\Facades\\DB::table('sap_data_sources')->where('id',$s->id)->value('credentials');echo json_encode(['id'=>$s->id,'version'=>$s->version,'encrypted'=>!str_contains($raw,"+json.dumps(sap_password)+"),'password_preserved'=>$s->credentials['password']==="+json.dumps(sap_password)+",'not_tested'=>$s->last_test_at===null]);")
    check('encrypted_storage_and_password_whitespace', stored['encrypted'] and stored['password_preserved'] and stored['not_tested'])
    check('registered_source_selected', cdp.js('new URL(location.href).searchParams.get("source_id")==='+json.dumps(str(stored['id']))))
    snapshot('03-saved-desktop')
    stage = 'replace credentials'
    cdp.js('document.querySelector("[data-sap-credential-settings] summary").click();true')
    value('[data-sap-credentials] [name=username]', sap_user)
    check('missing_password_native_validation', not cdp.js('document.querySelector("[data-sap-credentials]").checkValidity()'))
    value('[data-sap-credentials] [name=password]', replacement_password)
    cdp.js('document.querySelector("[data-sap-credentials]").requestSubmit();true')
    wait('!!document.querySelector("[role=status]") && document.body.innerText.includes("Kredensial SAP tersimpan") && document.readyState==="complete"')
    check('replacement_not_returned', no_returned_secrets())
    check('replacement_version_and_storage', php("$s=App\\Models\\SapDataSource::where('company_db','"+company_db+"')->sole();echo json_encode($s->version==="+str(stored['version']+1)+" && $s->last_test_at===null && $s->credentials['password']==="+json.dumps(replacement_password)+");"))
    snapshot('04-replaced-desktop')
    for width,height in [(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
        snapshot('05-existing-'+str(width))
        open_registration()
        snapshot('06-registration-'+str(width))
        cdp.js('document.querySelector("[data-sap-register]").closest("details")?.removeAttribute("open");true')
    stage = 'tabs'
    cdp.call('Emulation.setDeviceMetricsOverride', {'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    for tab in ['Test Koneksi','Sync Periode','Riwayat','Data Source']:
        cdp.call('Page.navigate', {'url':URL+'/workspace/sap?'+urllib.parse.urlencode({'source_id':stored['id'],'tab':tab})})
        wait('!!document.querySelector("#premium-shell[data-ready=true]") && document.readyState==="complete"')
        check('no_secrets_'+tab, no_returned_secrets())
    check('no_secrets_in_application_log', php("$p=storage_path('logs/laravel.log');$log=is_file($p)?file_get_contents($p):'';echo json_encode(!str_contains($log,"+json.dumps(sap_user)+")&&!str_contains($log,"+json.dumps(sap_password)+")&&!str_contains($log,"+json.dumps(replacement_password)+"));"))
    check('audit_chain_valid', php('echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());'))
except Exception as error:
    failure = {'stage':stage,'error':type(error).__name__}
finally:
    if cdp:
        check('no_javascript_errors', not ERRORS)
        check('requests_local_only', all(u.startswith(URL+'/') or u=='about:blank' or u.startswith('data:') for u in REQUESTS))
        check('no_test_sync_or_business_post', not any('/test' in u or '/sync' in u or '/approve' in u or '/reconcile' in u for u in REQUESTS))
        try:
            cdp.call('Browser.close')
        except Exception:
            pass
    if browser:
        try:
            browser.wait(timeout=10)
        except subprocess.TimeoutExpired:
            browser.terminate()
            browser.wait(timeout=10)
    if server:
        server.terminate()
        server.wait(timeout=10)
        log.close()
    if identity:
        cleaned = php("$u=App\\Models\\User::findOrFail("+str(identity['user_id'])+");foreach(App\\Models\\SapDataSource::where('company_id',"+str(identity['company_id'])+")->get() as $s){app(App\\Services\\Sap\\SapRegistry::class)->active($u,$s->id,false);}app(App\\Services\\SecurityAdministration::class)->companyActive($u,"+str(identity['company_id'])+",false);Illuminate\\Support\\Facades\\DB::transaction(function()use($u){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});echo json_encode(!$u->fresh()->is_active && app(App\\Services\\AuditTrailService::class)->verify());")
    result = {'scope':'SAP web credentials; isolated synthetic Testing only','checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'qa_retired_and_audit_valid':cleaned}
    (OUT/'browser-results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['summary','failure','processes_stopped','qa_retired_and_audit_valid']}))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
