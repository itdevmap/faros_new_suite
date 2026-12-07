"""Phase02/UI08 browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/phase-02/2026-11-16/ui08' / MODE
URL = 'http://127.0.0.1:8881'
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
email = 'phase02-'+secrets.token_hex(5)+'@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8881)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("app(App\\Services\\SecurityCatalog::class)->install();if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','system_admin')->value('id')]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['system_admin']]);echo json_encode(['created'=>true]);")
    created = True
    env = os.environ.copy()
    env['APP_ENV'], env['APP_URL'] = 'testing', URL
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
    wait('!!document.querySelector("[data-statements-v3][data-ready=true]") && document.querySelector("[data-st-page-image]").complete && document.querySelector("[data-st-page-image]").naturalWidth>0')
    snapshot('02-statements-preserved-1672x941')
    for module,ready,index in [('bank','bank','03'),('ar','ar','04'),('ap','ap','05'),('working-capital','wc','06')]:
        cdp.call('Page.navigate',{'url':URL+'/workspace/'+module})
        wait('!!document.querySelector("[data-'+ready+'-v3][data-ready=true]")')
        snapshot(index+'-'+ready+'-preserved-1672x941')
    cdp.call('Page.navigate',{'url':URL+'/workspace/administration'})
    if MODE=='before':
        wait('!!document.querySelector(".empty-state") && document.readyState==="complete"')
        snapshot('08-administration-1672x941')
    else:
        wait('!!document.querySelector("[data-control-v3][data-ready=true]")')
        snapshot('08-administration-1672x941')
        check('no_raw_blade',not cdp.js("/@(?:include|foreach|endif|endSlot)/.test(document.body.innerText)"))
        click('[data-control-dialog="new-role"]')
        check('role_dialog_and_focus',cdp.js("document.querySelector('#new-role').open && document.activeElement.name==='code'"))
        snapshot('09-role-dialog')
        click('#new-role [data-control-close]')
        check('dialog_closed',not cdp.js("document.querySelector('#new-role').open"))
        cdp.js("window.__pageSentinel='preserved';true")
        for tab,name in [('Pengguna','10-users'),('Company Access','11-company-access'),('Approval Workflow','12-approval-policy'),('Audit Trail','13-audit')]:
            stage='tab '+tab
            click('[data-control-tab="'+tab+'"]')
            wait('!!document.querySelector("[data-control-v3][data-ready=true]") && new URL(location.href).searchParams.get("tab")==='+json.dumps(tab))
            check('partial_navigation_'+name,cdp.js("window.__pageSentinel==='preserved'"))
            check('compiled_blade_'+name,not cdp.js("/@(?:include|foreach|endif|endSlot)/.test(document.body.innerText)"))
            snapshot(name)
            if tab=='Pengguna':
                click('[data-control-dialog="new-user"]')
                check('user_password_hidden',cdp.js("document.querySelector('#new-user input[name=password]').type==='password'"))
                click('#new-user [data-control-close]')
                value('input[name=q]','NO-MATCH-'+secrets.token_hex(4),'input')
                cdp.js("document.querySelector('.control-filter').requestSubmit();true")
                wait('document.body.innerText.includes("Tidak ada pengguna sesuai filter")')
                check('server_filter_empty',True)
                snapshot('10-users-empty')
                # Real form navigation resets only our JS sentinel; establish it again.
                cdp.js("window.__pageSentinel='preserved';true")
        stage='csrf rejection'
        cookies=cdp.call('Network.getCookies',{'urls':[URL]})['cookies']
        request=urllib.request.Request(URL+'/control/roles',data=b'code=csrf_negative&label=Rejected',headers={'Accept':'application/json','Origin':'https://untrusted.invalid','Cookie':'; '.join(c['name']+'='+c['value'] for c in cookies)},method='POST')
        try:
            with urllib.request.urlopen(request) as response: csrf_status=response.status
        except urllib.error.HTTPError as error: csrf_status=error.code
        check('cross_origin_missing_csrf_rejected',csrf_status==419,{'http_status':csrf_status})
        # Loader/double-click prevention and recoverable network error use an instrumented fetch boundary.
        cdp.js("window.__originalFetch=window.fetch;window.fetch=(...a)=>new Promise((resolve,reject)=>{window.__resolveFetch=()=>window.__originalFetch(...a).then(resolve,reject)});true")
        click('[data-refresh-preview]')
        check('refresh_pending_disabled',cdp.js("document.querySelector('[data-refresh-preview]').disabled && document.querySelector('#premium-shell').getAttribute('aria-busy')==='true'"))
        snapshot('14-loading')
        cdp.js("window.fetch=window.__originalFetch;window.__resolveFetch();true")
        wait('!document.querySelector("[data-refresh-preview]").disabled && !document.querySelector("#premium-shell").hasAttribute("aria-busy")')
        check('refresh_success',cdp.js("document.querySelector('[data-preview-toast]').innerText.includes('berhasil dimuat ulang')"))
        cdp.js("window.fetch=()=>Promise.reject(new Error('QA transport failure'));true")
        click('[data-refresh-preview]')
        wait('!!document.querySelector("[data-retry-preview]")')
        check('retry_after_error',cdp.js("!document.querySelector('[data-refresh-preview]').disabled && document.querySelector('[data-request-status]').getAttribute('role')==='alert'"))
        snapshot('15-request-error')
        cdp.js("window.fetch=window.__originalFetch;true")
        click('[data-retry-preview]')
        wait('document.querySelector("[data-request-status]").hidden')
        check('retry_recovered',True)
        click('[data-control-tab="Roles & Permissions"]')
        wait('!new URL(location.href).searchParams.get("tab") || new URL(location.href).searchParams.get("tab")==="Roles & Permissions"')
        for width,height in [(1600,1000),(1440,900),(1024,900),(390,844)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
            snapshot('16-administration-'+str(width),width==390)
            if width==390:
                click('[data-v3-sidebar-toggle]')
                check('mobile_navigation_open',cdp.js("document.querySelector('[data-control-v3]').classList.contains('v3-mobile-open') && !document.querySelector('#v3-sidebar').inert"))
                click('[data-v3-sidebar-scrim]')
                check('mobile_navigation_closed',cdp.js("document.querySelector('#v3-sidebar').inert"))
        check('audit_valid_after_browser',php("echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());"))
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
        cleaned = php("$u=App\\Models\\User::where('email','" + email + "')->first();if($u){Illuminate\\Support\\Facades\\DB::transaction(function()use($u){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});}echo json_encode(['retired'=>$u&&!$u->fresh()->is_active]);")['retired']
    result = {'scope':'Phase02/UI08','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'qa_identity_retired':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','qa_identity_retired']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
