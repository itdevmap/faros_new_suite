"""Isolated Testing intake UI; GET/status only, existing pending deliveries untouched."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent; APP=ROOT/'faros-app'
OUT=ROOT/'docs/evidence/intake-worker-recurrence/2026-12-12/browser'; OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php'); FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0); PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    proc=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+code,text=True,cwd=APP,capture_output=True,timeout=60,creationflags=FLAGS)
    if proc.returncode: raise RuntimeError('Guarded QA PHP failed')
    return json.loads(proc.stdout)
fixture=server=browser=cdp=log=None; REQUESTS=[]; ERRORS=[]; errors=[]; failure=None
result={'scope':'Synthetic Testing intake worker controls GET/status, no actual worker launch or finance mutation','checks':[],'screenshots':[]}
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)});print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value: raise RuntimeError(name)
try:
    fixture=php("$qa=require '../scripts/qa-holding-configuration.php';echo json_encode(Illuminate\\Support\\Facades\\DB::transaction(fn()=>$qa->seed("+json.dumps(PASSWORD)+"))); ")
    (OUT/'fixture-ids.json').write_text(json.dumps({k:v for k,v in fixture.items() if k!='operator'},indent=2))
    with socket.socket() as probe: probe.bind(('127.0.0.1',0));port=probe.getsockname()[1]
    env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_HOLDING_COMPANY_IDS='[]')
    log=(OUT/'server.log').open('w',encoding='utf8')
    server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S',f'127.0.0.1:{port}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
    for _ in range(100):
        try: urllib.request.urlopen(f'http://127.0.0.1:{port}/login',timeout=2).close();break
        except Exception: time.sleep(.1)
    tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
    nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
    exec(compile(ast.unparse(ast.Module(body=nodes,type_ignores=[])),'<owned-cdp>','exec'),globals())
    profile=Path(tempfile.mkdtemp(prefix='faros-holding-ui-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try: debug=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError): time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));cdp.socket.settimeout(60)
    cdp.on_event=lambda method,p: errors.append('runtime_exception') if method=='Runtime.exceptionThrown' else None
    for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
    def wait(expr,timeout=45):
        deadline=time.monotonic()+timeout
        while time.monotonic()<deadline:
            try:
                if cdp.js(expr):return
            except RuntimeError:pass
            time.sleep(.1)
        raise RuntimeError('UI readiness timeout')
    def nav(path):
        origin=cdp.js('performance.timeOrigin');cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{port}'+path});wait('performance.timeOrigin!=='+repr(origin)+' && document.readyState==="complete"')
    def capture(name,width,height):
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
        cdp.js('document.querySelector("[data-intake-worker]").scrollIntoView({block:"start"});true');time.sleep(.2)
        check(name+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
        (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name+'.png')
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    nav('/login');wait('!!document.querySelector("#email")')
    cdp.js("document.querySelector('#email').value="+json.dumps(fixture['operator']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
    wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
    nav('/workspace/statements?mode=operational&tab=Riwayat&environment=Testing')
    wait('!!document.querySelector("[data-intake-worker]")')
    check('worker_card_has_truthful_status',cdp.js('document.querySelector("[data-intake-worker]").textContent.includes("Scan & Parsing")'))
    check('admin_has_csrf_activation_form',cdp.js('(()=>{const f=document.querySelector("[data-intake-worker] form");return !!f && !!f.querySelector("[name=_token]").value && f.action.endsWith("/intake/worker/start")})()'))
    check('form_exposes_no_runtime_command',cdp.js('!document.querySelector("[data-intake-worker] [name=command], [data-intake-worker] [name=queue], [data-intake-worker] [name=environment]")'))
    for name,w,h in [('intake-worker-desktop',1672,941),('intake-worker-desktop1366',1366,900),('intake-worker-mobile',390,844)]:capture(name,w,h)
    cdp.js('window.workerStatus=null;fetch("/intake/worker/status",{headers:{Accept:"application/json"}}).then(r=>r.json()).then(s=>window.workerStatus=s);true')
    wait('window.workerStatus!==null')
    check('status_has_sanitized_worker_state',cdp.js('typeof workerStatus.running==="boolean" && !!workerStatus.label && !JSON.stringify(workerStatus).includes("php.exe") && !JSON.stringify(workerStatus).includes("password")'))
    check('no_javascript_exceptions',not errors)
    cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true");wait('location.pathname==="/login"')
except Exception as error:
    failure=type(error).__name__+': '+str(error)
    if cdp:
        try:(OUT/'failure.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
        except Exception:pass
finally:
    if cdp:
        try:cdp.call('Browser.close')
        except Exception:pass
    if browser:
        try:browser.wait(timeout=10)
        except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
    if server:server.terminate();server.wait(timeout=10)
    if log:log.close()
    if fixture:
        try:result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(fixture)) +",true);$qa=require '../scripts/qa-holding-configuration.php';echo json_encode($qa->retire($f));")
        except Exception:result['qa_retired']=False
    result.update(failure=failure,javascript_errors=errors,processes_stopped=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None))
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure,'retired':result.get('qa_retired')}),flush=True)
    if failure or not result.get('qa_retired'):raise SystemExit(1)
