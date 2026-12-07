"""Owned isolated Testing browser; synthetic invoices and submissions only."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/wc-ar-checklist/2026-11-22/browser'
OUT.mkdir(parents=True, exist_ok=True)
PHP = shutil.which('php')
FLAGS = getattr(subprocess, 'CREATE_NO_WINDOW', 0)
PASSWORD = secrets.token_hex(24) + 'Qa1!'
BOOT = "<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"

def php(code):
    p = subprocess.run([PHP, '-d', 'memory_limit=512M'], input=BOOT + "try{" + code + "}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}", text=True, cwd=APP, capture_output=True, timeout=300, creationflags=FLAGS)
    if p.returncode:
        raise RuntimeError(p.stderr[-180:])
    return json.loads(p.stdout)

server = browser = cdp = log = fixture = None
REQUESTS = []
ERRORS = []
result = {'basis': 'Synthetic Testing only; no real financial submission or SAP request', 'checks': [], 'screenshots': []}

def check(name, passed):
    result['checks'].append({'name': name, 'passed': bool(passed)})
    if not passed:
        raise RuntimeError('Check failed: ' + name)

try:
    fixture = php("$qa=require '../scripts/qa-wc-ar-checklist.php';echo json_encode($qa->seed(" + json.dumps(PASSWORD) + ")); ")
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    env = os.environ.copy()
    env.update(APP_ENV='testing', FAROS_AR_WORKSPACE='true', FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps({str(fixture['source_id']): 'IDR'}))
    log = (OUT / 'server.log').open('w', encoding='utf8')
    server = subprocess.Popen([PHP, '-d', 'memory_limit=512M', '-S', f'127.0.0.1:{port}', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=FLAGS)
    base = f'http://127.0.0.1:{port}'
    for _ in range(100):
        try:
            urllib.request.urlopen(base + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
    exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<owned-transport>', 'exec'), globals())
    profile = Path(tempfile.mkdtemp(prefix='faros-wc-ar-checklist-'))
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=FLAGS)
    for _ in range(100):
        try:
            debug_port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug_port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    cdp.socket.settimeout(45)
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)

    def wait(expr, timeout=90):
        start = time.monotonic()
        while time.monotonic() - start < timeout:
            try:
                if cdp.js(expr):
                    return
            except RuntimeError:
                pass
            time.sleep(.1)
        raise RuntimeError('Browser readiness timeout')

    def ready():
        wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')

    def nav(path):
        previous = cdp.js('performance.timeOrigin')
        cdp.call('Page.navigate', {'url': base + path})
        wait('performance.timeOrigin!==' + repr(previous))
        ready()

    def state():
        return cdp.js('''(()=>{const p=document.querySelector('[data-ar-checklist]');return {mounted:p?.dataset.mounted,count:p?.querySelector('[data-ar-count]')?.textContent,total:p?.querySelector('[data-ar-total]')?.textContent,rows:p?.querySelectorAll('[data-ar-invoice]').length,checked:p?.querySelectorAll('[data-ar-invoice]:checked').length,disabled:p?.querySelector('[data-ar-submit-button]')?.disabled,overflow:document.documentElement.scrollWidth>innerWidth}})()''')

    def capture(name, width, selector='[data-ar-checklist]'):
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 1050, 'deviceScaleFactor': 1, 'mobile': width < 600})
        cdp.js('document.querySelector(' + json.dumps(selector) + ')?.scrollIntoView({block:"start"});true')
        time.sleep(.2)
        check(name + ' has no page overflow', not state()['overflow'])
        (OUT / (name + '.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format': 'png'})['data']))
        result['screenshots'].append(name + '.png')

    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1672, 'height': 1050, 'deviceScaleFactor': 1, 'mobile': False})
    cdp.call('Page.navigate', {'url': base + '/login'})
    wait('!!document.querySelector("#email")')
    cdp.js("document.querySelector('#email').value=" + json.dumps(fixture['user']['email']) + ";document.querySelector('#password').value=" + json.dumps(PASSWORD) + ";document.querySelector('form').requestSubmit();true")
    wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
    cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value=' + json.dumps('sap:' + str(fixture['source_id'])) + ';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
    ready()
    path = '/workspace/working-capital?' + urllib.parse.urlencode({'mode': 'operational', 'tab': 'Rencana AR', 'bank_account_id': fixture['account_id']})
    nav(path)
    wait('document.querySelector("[data-ar-checklist]")?.dataset.mounted==="true"')
    check('checklist mounts with server pagination and empty selection', state()['rows'] == 25 and state()['count'] == '0' and state()['disabled'])
    cdp.js('document.querySelector("[data-ar-invoice]").click();true')
    selected_id = cdp.js('document.querySelector("[data-ar-invoice]:checked").value')
    check('checkbox updates selected count and enables submit', state()['count'] == '1' and not state()['disabled'])
    first_total = state()['total']
    previous = cdp.js('performance.timeOrigin')
    cdp.js('document.querySelector("[data-ar-pagination] a[rel=next]").click();true')
    wait('performance.timeOrigin!==' + repr(previous)); ready()
    check('selection and exact total survive next page', state()['count'] == '1' and state()['total'] == first_total and state()['rows'] == 6)
    cdp.js('document.querySelector("[data-ar-invoice]").click();true')
    check('selection includes invoices from two pages', state()['count'] == '2')
    previous = cdp.js('performance.timeOrigin')
    cdp.js('document.querySelector("[data-ar-search] input[name=ar_search]").value="not-found";document.querySelector("[data-ar-search]").requestSubmit();true')
    wait('performance.timeOrigin!==' + repr(previous)); ready()
    check('server search preserves selected off-page invoices', state()['count'] == '2' and state()['rows'] == 0)
    previous = cdp.js('performance.timeOrigin')
    cdp.js('document.querySelector("[data-ar-search] input[name=ar_search]").value="";document.querySelector("[data-ar-search]").requestSubmit();true')
    wait('performance.timeOrigin!==' + repr(previous)); ready()
    check('return from search restores visible checked invoice', state()['checked'] == 1 and state()['count'] == '2')
    capture('desktop-selection', 1672)
    capture('mobile-selection', 390)
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1672, 'height': 1050, 'deviceScaleFactor': 1, 'mobile': False})
    previous = cdp.js('performance.timeOrigin')
    cdp.js('document.querySelector("[data-ar-submit-button]").click();true')
    wait('performance.timeOrigin!==' + repr(previous)); ready()
    check('single click submits and displays history', cdp.js('document.body.textContent.includes("berhasil diajukan") && document.body.textContent.includes("Revisi 1")'))
    verification = php("$w=App\\Models\\CashWorkflow::where('kind','ar_selection')->where('company_id'," + str(fixture['company_id']) + ")->sole();app(App\\Services\\WorkingCapital\\CashEvidence::class)->workflow($w);echo json_encode(['status'=>$w->status,'count'=>count($w->payload['data']['selections']),'total'=>$w->payload['data']['amount'],'snapshots'=>App\\Models\\CashSnapshot::where('cash_workflow_id',$w->id)->count()]);")
    check('authenticated submitted proposal includes both pages and no approval snapshot', verification['status'] == 'submitted' and verification['count'] == 2 and verification['snapshots'] == 0)
    result['proposal'] = verification
    capture('desktop-submitted', 1672)
    capture('desktop-submitted-history', 1672, '[data-ar-history]')
    capture('mobile-submitted-history', 390, '[data-ar-history]')
    cdp.js('document.querySelector("[data-ar-all]").click();true')
    check('select current page does not select unseen invoices', state()['count'] == '25')
    cdp.js('document.querySelector("[data-ar-clear]").click();true')
    check('clear selection disables empty submission', state()['count'] == '0' and state()['disabled'])
    nav(path.replace('Rencana+AR', 'Forecast'))
    check('related Forecast retains approved-evidence flow', cdp.js('document.body.textContent.includes("Forecast") && !document.querySelector("[data-ar-checklist]")'))
    check('no browser JavaScript errors', not ERRORS)
    result['network_origins'] = sorted(set(urllib.parse.urlsplit(url).scheme + '://' + urllib.parse.urlsplit(url).netloc for url in REQUESTS))
    check('all HTTP browser requests remain on owned loopback server', all(url.startswith(base + '/') for url in REQUESTS if urllib.parse.urlsplit(url).scheme in ['http', 'https']))
    result['status'] = 'PASS'
except Exception as e:
    result['status'] = 'FAIL'
    result['error'] = str(e)[:240]
finally:
    if cdp:
        try:
            cdp.js('document.querySelector(\'form[action$="/logout"]\')?.requestSubmit();true')
            time.sleep(.2)
            cdp.call('Browser.close')
        except Exception:
            pass
    if browser:
        try:
            browser.wait(timeout=10)
        except subprocess.TimeoutExpired:
            browser.terminate()
    if server:
        server.terminate(); server.wait(timeout=10)
    if log:
        log.close()
    if fixture:
        try:
            retirement = php("Illuminate\\Support\\Facades\\DB::transaction(function(){App\\Models\\User::whereIn('id'," + json.dumps(fixture['actors']) + ")->update(['is_active'=>false]);App\\Models\\SapDataSource::whereKey(" + str(fixture['source_id']) + ")->update(['is_active'=>false]);App\\Models\\Company::whereKey(" + str(fixture['company_id']) + ")->update(['is_active'=>false]);});echo json_encode(['owned_synthetic_retired'=>true]);")
            result['cleanup'] = retirement
        except Exception as e:
            result['cleanup_error'] = str(e)[:180]
    (OUT / 'result.json').write_text(json.dumps(result, indent=2), encoding='utf8')
    print(json.dumps({'status': result['status'], 'checks': len(result['checks']), 'error': result.get('error'), 'screenshots': result['screenshots']}))
if result['status'] != 'PASS':
    raise SystemExit(1)
