"""Operational visual parity QA on guarded synthetic Testing schema; no ERP requests/sync."""
import ast
from final_premium_transport import stable_cdp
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
OUT = ROOT / 'docs/evidence/dashboard-operational-verification/2026-11-18/synthetic-browser'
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
    cdp = stable_cdp(CDP)(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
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
    stage = 'simulation overview baseline'
    navigate('/dashboard')
    def geometry():
        return cdp.js('Object.fromEntries([...document.querySelectorAll("[data-geometry]")].map(e=>{const r=e.getBoundingClientRect();return [e.dataset.geometry,{x:r.x,y:r.y,width:r.width,height:r.height}]}))')
    baseline=geometry()
    snapshot('01-simulation-dashboard-1672')
    check('fixture_uses_canonical_page',cdp.js('!!document.querySelector("[data-canonical-page=dashboard]")'))
    stage = 'operational overview'
    choose('sap:' + str(identity['sources'][0]))
    navigate('/dashboard')
    wait('!!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    actual=geometry()
    (OUT/'layout-comparison.json').write_text(json.dumps({'baseline':baseline,'actual':actual},indent=2))
    required=['header','kpis','middle','chart','progress','bottom','budget','closing','alerts','activity']
    for key in required:
        check('same_dashboard_panel_' + key, key in baseline and key in actual)
        if key in baseline and key in actual:
            check('same_panel_column_and_width_' + key, abs(baseline[key]['x']-actual[key]['x'])<=1 and abs(baseline[key]['width']-actual[key]['width'])<=1)
            check('same_panel_rectangle_' + key, all(abs(baseline[key][axis]-actual[key][axis])<=1 for axis in ['x','y','width','height']))
    check('same_four_kpi_labels', cdp.js('[...document.querySelectorAll("[data-operational-kpis] h2")].map(e=>e.textContent).join("|") === "Bank Difference|Piutang Outstanding|Utang Outstanding|Projected Cash"'))
    check('report_filters_not_overview', cdp.js('!document.querySelector(".management-filters") && !document.querySelector("nav.control-tabs")'))
    check('same_base_dashboard_css', cdp.js('!!document.querySelector(".v3-finance-dashboard") && !document.querySelector("link[href*=workspace-parity]") && !document.querySelector("link[href*=operations-v3]")'))
    check('empty_data_no_fake_points', cdp.js('document.querySelectorAll("[data-live-chart] circle").length===0 && !/NaN|Infinity/.test(document.querySelector("[data-live-chart] svg").outerHTML)'))
    check('unknown_progress_not_zero', cdp.js('document.querySelector(".v3-progress-row .v3-ring b").textContent!=="0%"'))
    snapshot('02-operational-dashboard-1672')
    choose('sap:' + str(identity['sources'][1]))
    navigate('/dashboard')
    wait('!!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('second_companydb_same_page',cdp.js('!!document.querySelector("[data-canonical-page=dashboard]")'))
    snapshot('02b-second-companydb-dashboard-1672')
    choose('sap:' + str(identity['sources'][0]))
    navigate('/dashboard')
    stage = 'overview interactions'
    cdp.js('document.querySelector("[data-live-chart-mode=ar]").click();true')
    check('ar_chart_control_works', cdp.js('document.querySelector("[data-live-chart-mode=ar]").getAttribute("aria-pressed")==="true" && document.querySelector("[data-live-actual-label]").textContent.includes("Penerimaan")'))
    cdp.js('document.querySelector("[data-live-chart-mode=ap]").click();true')
    check('ap_chart_control_works', cdp.js('document.querySelector("[data-live-chart-mode=ap]").getAttribute("aria-pressed")==="true"'))
    cdp.js('document.querySelector("[data-live-toggle]").click();true')
    check('exact_value_table_available', cdp.js('!document.querySelector("#live-chart-data").hidden'))
    cdp.js('document.querySelector("[data-live-toggle]").click();document.querySelector("[data-live-chart-mode=cash]").click();true')
    cdp.js('document.querySelector(".live-dashboard-details summary").click();true')
    check('detail_link_retains_scope', cdp.js('document.querySelector(".live-dashboard-details a").href.includes("details=1")'))
    cdp.js('document.querySelector(".live-dashboard-details summary").click();true')
    for width in [1024,390]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':900,'deviceScaleFactor':1,'mobile':width<760})
        snapshot('03-operational-dashboard-' + str(width))
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    stage='native period actual HTTP validation'
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.js('document.querySelector("[data-dashboard-period-open]").click();true')
    check('native_period_opens',cdp.js('document.querySelector("#dashboard-period-details").open'))
    cdp.js('document.querySelector("[data-dashboard-period-filter] input[name=period_start]").value="2026-10-01";document.querySelector("[data-dashboard-period-filter] input[name=cutoff]").value="2026-10-31";document.querySelector("[data-dashboard-period-filter]").requestSubmit();true')
    wait('location.search.includes("2026-10-31") && !!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('native_period_returns_same_dashboard',cdp.js('document.querySelector("[data-dashboard-period-filter] input[name=cutoff]").value==="2026-10-31"'))
    cdp.js('document.querySelector("[data-dashboard-period-filter] input[name=period_start]").value="2026-11-02";document.querySelector("[data-dashboard-period-filter] input[name=cutoff]").value="2026-11-01";document.querySelector("[data-dashboard-period-filter]").requestSubmit();true')
    wait('!!document.querySelector("#dashboard-filter-errors") && !!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('invalid_period_feedback_real_http',cdp.js('document.querySelector("#dashboard-filter-errors").getAttribute("role")==="alert"'))
    check('validation_feedback_uses_error_color',cdp.js('getComputedStyle(document.querySelector("#dashboard-filter-errors")).backgroundColor==="rgb(255, 243, 242)"'))
    snapshot('03b-invalid-period-feedback')
    stage='report details and return'
    navigate('/dashboard?mode=operational&details=1')
    check('management_filter_and_capture_retained',cdp.js('!!document.querySelector(".management-filters") && !!document.querySelector(".control-tabs")'))
    snapshot('04-management-details')
    navigate('/dashboard?mode=operational&tab=Bank')
    check('bank_report_tab_retained',cdp.js('!!document.querySelector(".management-table") && !document.querySelector("[data-live-dashboard]")'))
    navigate('/dashboard')
    wait('!!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('navigation_returns_to_overview',cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][0]))))
    stage='Dashboard loading and browser-local network error'
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':1200,'downloadThroughput':10000000,'uploadThroughput':10000000})
    cdp.js('document.querySelector("[data-refresh-preview]").click();true')
    wait('!!document.querySelector("#premium-shell[aria-busy=true]")')
    check('loading_has_busy_state_and_disabled_refresh',cdp.js('document.querySelector("[data-refresh-preview]").disabled && !document.querySelector("[data-request-status]").hidden'))
    snapshot('04b-operational-loading')
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
    wait('!document.querySelector("#premium-shell[aria-busy=true]")')
    cdp.call('Network.emulateNetworkConditions',{'offline':True,'latency':0,'downloadThroughput':0,'uploadThroughput':0})
    cdp.js('document.querySelector("[data-refresh-preview]").click();true')
    wait('!!document.querySelector("[data-request-status].error [data-retry-preview]")')
    check('error_retains_canonical_dashboard_and_retry',cdp.js('!!document.querySelector("[data-canonical-page=dashboard]") && document.querySelector("[data-request-status]").getAttribute("role")==="alert"'))
    snapshot('04c-operational-network-error')
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
    cdp.js('document.querySelector("[data-retry-preview]").click();true')
    wait('document.querySelector("[data-request-status]").hidden && !!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('network_retry_retains_selected_source',cdp.js('document.querySelector("[data-global-source]").dataset.sourceId===' + json.dumps(str(identity['sources'][0]))))
    stage='global source changes with same overview'
    choose('faros:Testing')
    navigate('/dashboard')
    wait('!!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('faros_testing_uses_same_overview',cdp.js('!!document.querySelector("[data-live-dashboard]")'))
    choose('preview')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('simulation_keeps_accepted_chart',cdp.js('!!document.querySelector("[data-live-chart] circle") && !!document.querySelector("[data-canonical-page=dashboard]")'))
    navigate('/dashboard')
    wait('!!document.querySelector("[data-live-dashboard][data-mounted=true]")')
    check('chart_readable_y_axis',cdp.js('document.querySelectorAll("[data-chart-axis=y]").length===6'))
    check('chart_forecast_area',cdp.js('!!document.querySelector("[data-chart-area=forecast]")'))
    check('no_future_actual_area',cdp.js('!document.querySelector("[data-chart-area=actual]")'))
    check('four_working_kpi_destinations',cdp.js('[...document.querySelectorAll(".v3-kpis>a")].map(e=>new URL(e.href).pathname).join("|")==="/workspace/bank|/workspace/ar|/workspace/ap|/workspace/working-capital"'))
    check('no_dead_activity_anchor',cdp.js('[...document.querySelectorAll(".v3-activity a")].every(e=>!e.hash)'))
    (OUT/'final-fold.json').write_text(json.dumps(cdp.js('({viewport:[innerWidth,innerHeight],kpi:document.querySelector("[data-geometry=kpis]").getBoundingClientRect().y,activity:document.querySelector("[data-geometry=activity]").getBoundingClientRect().bottom})'),indent=2))
    check('reference_primary_fold',cdp.js('document.querySelector("[data-geometry=kpis]").getBoundingClientRect().y<=155 && document.querySelector("[data-geometry=activity]").getBoundingClientRect().bottom<=941'))
    snapshot('05-fixture-final-1672')
    for index,module in enumerate(['bank','ar','ap','working-capital']):
        stage='kpi_navigation_'+module
        navigate('/dashboard')
        cdp.js('document.querySelectorAll(".v3-kpis>a")['+str(index)+'].click();true')
        wait('location.pathname==="/workspace/'+module+'" && !!document.querySelector("[data-canonical-page]")')
        check(stage,True)
    (OUT/'layout-comparison.json').write_text(json.dumps({'viewport':1672,'simulation':baseline,'operational':actual},indent=2),encoding='utf8')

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
    result = {'scope': 'Dashboard structural parity and management details; isolated synthetic Testing identities; no ERP or finance sync', 'checks': CHECKS, 'summary': {s: sum(c['status'] == s for c in CHECKS) for s in ['PASS', 'FAIL']}, 'screenshots': SCREENS, 'failure': failure, 'qa_retired_and_audit_valid': cleaned, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None) and (not second_server or second_server.poll() is not None))}
    (OUT / 'browser-results.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf8')
    print(json.dumps({k: result[k] for k in ['summary', 'failure', 'qa_retired_and_audit_valid', 'processes_stopped']}))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
