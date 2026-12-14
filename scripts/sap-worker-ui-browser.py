"""Normal-login SAP worker controls; guarded Testing DB, empty sap queue, owned worker only."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/sap-worker-ui/2026-12-12/browser'
OUT.mkdir(parents=True, exist_ok=True)
PHP = shutil.which('php')
FLAGS = getattr(subprocess, 'CREATE_NO_WINDOW', 0)
PASSWORD = secrets.token_hex(24) + 'Qa1!'
QA_TABLE = 'scan_qa_jobs_' + secrets.token_hex(5)
QA_READY = False
BOOT = "<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"

def php(code):
    env = os.environ.copy()
    if QA_READY: env['DB_QUEUE_TABLE'] = QA_TABLE
    result = subprocess.run([PHP], input=BOOT + code, text=True, cwd=APP, env=env, capture_output=True, timeout=60, creationflags=FLAGS)
    if result.returncode:
        raise RuntimeError('Guarded PHP check failed; inspect private local diagnostic.')
    return json.loads(result.stdout)

REQUESTS, ERRORS = [], []
result = {'scope': 'Synthetic Testing, empty SAP queue; no real SAP, finance or source mutation', 'checks': [], 'screenshots': []}
server = browser = cdp = log = fixture = None
owned_worker = False
failure = None

def check(name, value):
    result['checks'].append({'name': name, 'passed': bool(value)})
    print(('PASS ' if value else 'FAIL ') + name, flush=True)
    if not value:
        raise RuntimeError('Check failed: ' + name)

def worker():
    return php("$r=app(App\\Services\\Sap\\SapRuntime::class);$p=is_file($r->path().'.json')?json_decode(file_get_contents($r->path().'.json'),true):[];echo json_encode(['worker'=>$r->worker(),'pid'=>$p['pid']??null,'jobs'=>Illuminate\\Support\\Facades\\DB::table(config('queue.connections.database.table'))->where('queue','sap')->count()]);")

try:
    before_worker = worker()
    check('testing_managed_worker_absent_before_isolated_probe', not before_worker['worker']['running'])
    create = subprocess.run([PHP,str(ROOT/'scripts/intake-scan-qa-queue.php'),QA_TABLE],cwd=APP,capture_output=True,creationflags=FLAGS)
    if create.returncode: raise RuntimeError('Temporary Testing transport creation refused')
    QA_READY = True
    result['transport'] = 'Temporary empty Testing-only jobs table; existing jobs retained'
    check('isolated_sap_transport_empty_before_start', worker()['jobs'] == 0)
    fixture = php("$qa=require '../scripts/qa-sap-source-picker.php';echo json_encode($qa->seed(" + json.dumps(PASSWORD) + "));")
    source_id = fixture['testing_id']
    def finance_state():
        return php("$ids=" + json.dumps(fixture['source_ids']) + ";echo json_encode(['original_sap_jobs'=>Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue','sap')->orderBy('id')->get(['id','attempts','reserved_at','available_at']),'runs'=>App\\Models\\SapSyncRun::count(),'snapshots'=>App\\Models\\SapSnapshot::count(),'sources'=>App\\Models\\SapDataSource::whereIn('id',$ids)->orderBy('id')->get(['id','version','is_active','last_test_at']),'cases'=>App\\Models\\ReconciliationCase::count(),'workflows'=>App\\Models\\CashWorkflow::count()]);")
    baseline = finance_state()
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0)); port = probe.getsockname()[1]
    env = os.environ.copy()
    env.update(APP_ENV='testing', QUEUE_CONNECTION='database', DB_QUEUE_TABLE=QA_TABLE)
    log = (OUT / 'server.log').open('w', encoding='utf8')
    server = subprocess.Popen([PHP, '-d', 'memory_limit=512M', '-S', '127.0.0.1:' + str(port), '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP/'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=FLAGS)
    for _ in range(100):
        try: urllib.request.urlopen(f'http://127.0.0.1:{port}/login', timeout=2).close(); break
        except Exception: time.sleep(.1)
    tree = ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
    nodes = [n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP']
    src = ast.unparse(ast.Module(body=nodes, type_ignores=[])).replace('message = json.loads(raw)', "message = json.loads(raw)\n            if message.get('method') and hasattr(self,'on_event'):\n                self.on_event(message['method'],message.get('params',{}))")
    exec(compile(src, '<owned-cdp>', 'exec'), globals())
    profile = Path(tempfile.mkdtemp(prefix='faros-sap-worker-ui-'))
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=FLAGS)
    for _ in range(100):
        try: debug_port = (profile/'DevToolsActivePort').read_text().splitlines()[0]; break
        except (OSError, IndexError): time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug_port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    cdp.socket.settimeout(30)
    def event(method, payload):
        if method == 'Network.requestWillBeSent':
            result.setdefault('requests', []).append({'method': payload['request']['method'], 'path': urllib.parse.urlparse(payload['request']['url']).path})
    cdp.on_event = event
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']: cdp.call(method)
    cdp.call('Emulation.setDeviceMetricsOverride', {'width':1672, 'height':941, 'deviceScaleFactor':1, 'mobile':False})
    def wait(expression, timeout=35):
        deadline = time.monotonic() + timeout
        while time.monotonic() < deadline:
            if cdp.js(expression): return
            time.sleep(.1)
        raise RuntimeError('Browser readiness timeout: ' + expression)
    def nav(path):
        origin = cdp.js('performance.timeOrigin')
        cdp.call('Page.navigate', {'url':f'http://127.0.0.1:{port}' + path})
        wait('performance.timeOrigin!==' + repr(origin) + ' && document.readyState==="complete"')
    def page(tab='Riwayat'):
        nav('/workspace/sap?' + urllib.parse.urlencode({'tab':tab, 'source_id':source_id}))
        wait('document.querySelector("#premium-shell")?.dataset.ready==="true" && !!document.querySelector("[data-sap-worker][data-mounted]")')
    def login(user_id):
        email = php('echo json_encode(App\\Models\\User::findOrFail(' + str(user_id) + ')->email);')
        nav('/login')
        wait('!!document.querySelector("#email")')
        cdp.js("document.querySelector('#email').value=" + json.dumps(email) + ";document.querySelector('#password').value=" + json.dumps(PASSWORD) + ";document.querySelector('form').requestSubmit();true")
        wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
    def logout():
        cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true")
        wait('location.pathname==="/login"')
    def screenshot(name, width=1672, height=941):
        cdp.call('Emulation.setDeviceMetricsOverride', {'width':width, 'height':height, 'deviceScaleFactor':1, 'mobile':width<600})
        cdp.js('scrollTo(0,0);true')
        time.sleep(.2)
        (OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format':'png'})['data']))
        result['screenshots'].append(name)
    login(fixture['admin_id']); page()
    check('stopped_worker_visible_and_admin_start_enabled', cdp.js('document.querySelector("[data-worker-badge]").textContent==="Tidak aktif" && !document.querySelector("[data-worker-start]").disabled'))
    screenshot('worker-stopped-desktop.png')
    # Laravel accepts Sec-Fetch-Site:same-origin independently of tokens. Probe
    # a foreign-origin request with the authenticated cookie in memory only.
    cookies = cdp.call('Network.getCookies')['cookies']
    cookie_header = '; '.join(c['name'] + '=' + c['value'] for c in cookies)
    csrf_request = urllib.request.Request(f'http://127.0.0.1:{port}/sap/worker/start', data=b'', headers={'Cookie':cookie_header,'Accept':'application/json','Sec-Fetch-Site':'cross-site','Origin':'https://foreign.example.invalid'})
    try:
        csrf = urllib.request.urlopen(csrf_request).status
    except urllib.error.HTTPError as error:
        csrf = error.code
    check('foreign_origin_without_csrf_token_rejected', csrf == 419)
    check('csrf_failure_did_not_launch', not worker()['worker']['running'])
    owned_worker = True  # On partial launch failures cleanup targets only this previously absent Testing worker.
    cdp.js('document.querySelector("[data-sap-worker-start]").requestSubmit();true')
    check('activation_has_pending_state', cdp.js('document.querySelector("[data-sap-worker]").getAttribute("aria-busy")==="true" && document.querySelector("[data-worker-start]").disabled'))
    wait('document.querySelector("[data-sap-worker]").dataset.workerState==="running"', timeout=40)
    active = worker()
    check('browser_post_started_real_managed_testing_worker', active['worker']['running'] and active['jobs'] == 0)
    check('active_state_disables_duplicate_start', cdp.js('document.querySelector("[data-worker-badge]").textContent==="Aktif" && document.querySelector("[data-worker-start]").disabled'))
    duplicate = cdp.js("(async()=>{const f=document.querySelector('[data-sap-worker-start]');const r=await fetch(f.action,{method:'POST',body:new FormData(f),headers:{Accept:'application/json'}});const d=await r.json();return {status:r.status,state:d.state}})()")
    check('duplicate_post_retains_same_managed_process', duplicate == {'status':200,'state':'running'} and worker()['pid'] == active['pid'])
    screenshot('worker-active-desktop.png')
    for tab in ['Data Source', 'Test Koneksi', 'Sync Periode', 'Riwayat']:
        page(tab)
        check('panel_on_' + tab.replace(' ','_'), cdp.js('document.querySelector("[data-worker-badge]").textContent==="Aktif"'))
    screenshot('worker-active-mobile.png',390,844)
    check('mobile_panel_and_page_have_no_horizontal_overflow', cdp.js('document.documentElement.scrollWidth<=innerWidth && document.querySelector("[data-sap-worker]").getBoundingClientRect().right<=innerWidth'))
    check('mobile_controls_have_accessible_names', cdp.js('document.querySelector("[data-worker-refresh]").textContent==="Periksa Status" && !!document.querySelector("[data-sap-worker]").getAttribute("aria-labelledby")'))
    # Simulate a status GET failure without changing server or worker state.
    cdp.js("window.qaFetch=window.fetch;window.fetch=(input,options)=>String(input).includes('/sap/worker/status')?Promise.reject(new Error('QA network interruption')):window.qaFetch(input,options);document.querySelector('[data-worker-refresh]').click();true")
    wait('!document.querySelector("[data-worker-feedback]").hidden')
    check('network_failure_has_retry_and_no_false_stopped_state', cdp.js('document.querySelector("[data-worker-badge]").textContent==="Aktif" && !document.querySelector("[data-worker-refresh]").disabled'))
    cdp.js("window.fetch=window.qaFetch;document.querySelector('[data-worker-refresh]').click();true")
    wait('!document.querySelector("[data-sap-worker]").hasAttribute("aria-busy") && document.querySelector("[data-worker-feedback]").hidden')
    check('manual_status_retry_recovers', cdp.js('document.querySelector("[data-worker-badge]").textContent==="Aktif"'))
    check('finance_and_source_state_unchanged_by_worker_controls', finance_state() == baseline)
    audit = php("$e=App\\Models\\AuditEvent::where('actor_id',"+str(fixture['admin_id'])+")->where('action','like','worker.%')->get();echo json_encode(['actions'=>$e->pluck('action'),'valid'=>$e->every(fn($r)=>app(App\\Services\\AuditTrailService::class)->authenticate($r->id))]);")
    check('real_start_and_duplicate_events_authenticated', audit['valid'] and all(a in audit['actions'] for a in ['worker.start_requested','worker.start_observed','worker.start_skipped']))
    logout(); login(fixture['user']['id']); page()
    check('operator_sees_status_without_activation_control', cdp.js('!!document.querySelector("[data-worker-refresh]") && !document.querySelector("[data-worker-start]")'))
    denied = cdp.js("(async()=>{const token=document.querySelector('form[action$=\"/logout\"] input[name=_token]').value;const r=await fetch('/sap/worker/start',{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':token}});return r.status})()")
    check('operator_direct_post_denied_on_server', denied == 403)
    logout()
    check('no_javascript_runtime_exceptions', not ERRORS)
    check('no_sap_sync_or_financial_post', not any(r['method']=='POST' and r['path'] not in ['/login','/logout','/sap/worker/start'] for r in result['requests']))
except Exception as error:
    failure = type(error).__name__ + ': ' + str(error)
    if cdp:
        try: (OUT/'failure.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
        except Exception: pass
finally:
    if owned_worker:
        try:
            subprocess.run([PHP,'artisan','faros:sap:stop','--env=testing'],cwd=APP,capture_output=True,timeout=15,creationflags=FLAGS)
            for _ in range(40):
                if not worker()['worker']['running']: break
                time.sleep(.1)
            result['owned_testing_worker_stopped'] = not worker()['worker']['running']
        except Exception: result['owned_testing_worker_stopped'] = False
    if cdp:
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server: server.terminate(); server.wait(timeout=10)
    if log: log.close()
    if fixture:
        try:
            result['qa_retired'] = php('$f=json_decode('+json.dumps(json.dumps(fixture)) + ",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception: result['qa_retired'] = False
    if QA_READY and (not owned_worker or result.get('owned_testing_worker_stopped')):
        drop = subprocess.run([PHP,str(ROOT/'scripts/intake-scan-qa-queue.php'),QA_TABLE,'--drop-empty'],cwd=APP,capture_output=True,creationflags=FLAGS)
        result['empty_transport_dropped'] = drop.returncode == 0
    result['javascript_errors'] = ERRORS
    result['failure'] = failure
    result['processes_stopped'] = (server is None or server.poll() is not None) and (browser is None or browser.poll() is not None)
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
    print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure,'qa_retired':result.get('qa_retired'),'owned_worker_stopped':result.get('owned_testing_worker_stopped')}),flush=True)
    if failure or not result.get('qa_retired') or not result.get('owned_testing_worker_stopped'): raise SystemExit(1)
