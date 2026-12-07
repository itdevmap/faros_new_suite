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
OUT = ROOT / 'docs/evidence/final-premium/2026-11-18/synthetic-final'
URL = 'http://127.0.0.1:8885'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes = [n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
exec(compile(ast.Module(body=nodes, type_ignores=[]), '<existing-qa-transport>', 'exec'), globals())
from final_premium_transport import stable_cdp
CDP = stable_cdp(CDP)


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
    php("$u=App\\Models\\User::findOrFail("+str(identity['user_id'])+");foreach([1,2,3] as $i)app(App\\Services\\Intake\\StatementIntake::class)->account($u,['company_id'=>"+str(identity['company_id'])+",'environment'=>'Testing','bank_code'=>'QA_BANK_'.$i,'account_number'=>'QAUI000000'.$i,'currency_code'=>'IDR']);echo json_encode(true);")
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
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1366, 'height': 900, 'deviceScaleFactor': 1, 'mobile': False})
    stage='login'
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.call('Page.navigate',{'url':URL+'/login'})
    wait('!!document.querySelector("#email") && document.readyState==="complete"')
    cdp.js('document.querySelector("#email").value='+json.dumps(email)+';document.querySelector("#password").value='+json.dumps(password)+';document.querySelector("form").requestSubmit();true')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-global-source][data-mounted=true]")')
    modules={
        'statements':['Email Inbox','Upload Manual','PDF OCR Review','Spreadsheet Mapping','Review & Approval','Riwayat'],
        'bank':['Matching','Transfer','Selisih & Issue','Bank-to-GL','Laporan'],
        'ar':['Invoice','Incoming Payment','Credit Memo','Alokasi','Aging & AR-to-GL'],
        'ap':['Tagihan','Outgoing Payment','Credit Memo','Alokasi','Aging & AP-to-GL'],
        'working-capital':['Ringkasan','Saldo Cut-off','Budget Mingguan','Rencana AR','Rencana AP','Forecast','Funding Holding','Budget vs Actual','Laporan'],
        'sap':['Data Source','Test Koneksi','Sync Periode','Riwayat'],
        'administration':['Roles','Pengguna','Menu Permissions','Action Permissions','Company Access','Approval Matrix','Audit Trail']}
    structures={}
    deep_records=[]
    canonical_selectors={'dashboard':'.v3-kpis>*','statements':'.canonical-inbox-grid>*','bank':'.canonical-bank-grid>*','ar':'.canonical-documents-grid>*','ap':'.canonical-documents-grid>*','working-capital':'.canonical-wc-frame>*','reports':'.rc-workspace>*','sap':'.sap-setup-grid>*','administration':'.control-kpis>*','management-report':'.management-two>*'}
    for label,source_choice in [('fixture','preview'),('source-a','sap:'+str(identity['sources'][0])),('source-b','sap:'+str(identity['sources'][1])),('faros-testing','faros:Testing'),('faros-production','faros:Production')]:
        stage=label+' source switch'
        stamp=cdp.js('window.__canonicalNavigationStamp=String(Math.random())')
        choose(source_choice)
        check(label+'_source_switch_without_document_reload',cdp.js('window.__canonicalNavigationStamp')==stamp)
        pages=[('dashboard','/dashboard',0)]
        for module,tabs in modules.items():
            pages += [(module,'/workspace/'+module+'?'+urllib.parse.urlencode({'tab':tab}),i) for i,tab in enumerate(tabs)]
        pages += [('reports','/reports?kind='+kind,i) for i,kind in enumerate(['bank','ar','ap','working_capital','consolidated','audit_closing'])]
        pages += [('management-report','/dashboard?'+urllib.parse.urlencode({'details':1,'tab':tab}),i) for i,tab in enumerate(['Ringkasan','Bank','AR','AP','Exceptions','SLA','Closing Readiness','Riwayat'])]
        for module,path,index in pages:
            stage=label+' '+module+' '+str(index)
            navigate(path)
            wait('document.querySelector("#premium-shell").dataset.ready==="true"')
            check(stage+'_canonical',cdp.js('!!document.querySelector("[data-canonical-page='+module+']") && !!document.querySelector("[data-control-v3]") && !document.querySelector("[data-dashboard-module],[data-bank-module],[data-ar-module],[data-ap-module],[data-wc-module],[data-statements-module]")'))
            deep_records.append({'source':label,'module':module,'tab':index,'descriptor':cdp.js('({kpis:[...document.querySelectorAll(".v3-kpis h2")].map(e=>e.textContent.trim()),cards:[...document.querySelectorAll("#main-content .v3-card-heading h2")].map(e=>e.textContent.trim()),tabs:[...document.querySelectorAll(".control-tabs a")].map(e=>e.textContent.trim()),tables:[...document.querySelectorAll("#main-content table thead")].map(e=>[...e.querySelectorAll("th")].map(t=>t.textContent.trim()))})')})

            snapshot(label+'-'+module+'-'+str(index)+'-1672')
            if index==0:
                selector=canonical_selectors[module]
                structures.setdefault(module,{})[label]=cdp.js('Array.from(document.querySelectorAll('+json.dumps(selector)+')).map(e=>{let r=e.getBoundingClientRect();return {x:r.x,width:r.width}})')
            if label=='fixture' and module in ['statements','bank','ar','ap','working-capital','reports','management-report']:
                check(stage+'_no_financial_submit',cdp.js('Array.from(document.querySelectorAll("#main-content form[method=post] button[type=submit]")).every(b=>b.disabled)'))
        if label=='faros-testing':
            navigate('/workspace/statements?tab=Upload%20Manual')
            check('multiple_accounts_one_company_visible',cdp.js('document.querySelectorAll("[data-canonical-page=bank-master] tbody tr").length===3'))
            snapshot('multi-bank-master-1672')
    for module,contexts in structures.items():
        for label in ['source-a','source-b','faros-testing','faros-production']:
            fixture=contexts['fixture'];other=contexts[label]
            check(module+'_'+label+'_same_geometry',bool(fixture) and len(fixture)==len(other) and all(abs(a['x']-b['x'])<=1 and abs(a['width']-b['width'])<=1 for a,b in zip(fixture,other)))
    deep_baseline={(r['module'],r['tab']):r['descriptor'] for r in deep_records if r['source']=='fixture'}
    for record in deep_records:
        if record['source']=='fixture':continue
        for field in ['kpis','cards','tabs','tables']:
            check(record['source']+'_'+record['module']+'_'+str(record['tab'])+'_'+field+'_same_structure',record['descriptor'][field]==deep_baseline[(record['module'],record['tab'])][field])
    (OUT/'deep-structure-comparison.json').write_text(json.dumps(deep_records,indent=2),encoding='utf8')
    stage='toolbar and partial navigation'
    navigate('/dashboard')
    cdp.js('document.querySelector(".canonical-toolbar details").open=true;const s=document.querySelector("[data-menu-search]");s.value="bank";s.dispatchEvent(new Event("input"));true')
    check('menu_search_filters_navigation',cdp.js('Array.from(document.querySelectorAll("[data-menu-result]:not([hidden])")).every(a=>a.textContent.toLowerCase().includes("bank"))'))
    cdp.js('document.querySelector(".canonical-toolbar details").open=false;true')
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':900,'downloadThroughput':10000000,'uploadThroughput':10000000})
    cdp.js('document.querySelector(".v3-nav[href*=bank]").click();true')
    wait('!!document.querySelector("#premium-shell[aria-busy=true]")')
    snapshot('loading-state-1672')
    wait('location.pathname==="/workspace/bank" && document.querySelector("#premium-shell").dataset.ready==="true"')
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
    stage='request error'
    cdp.call('Network.setBlockedURLs',{'urls':['*qa_ui_fail*']})
    cdp.js('const a=document.createElement("a");a.href="/workspace/bank?tab=Matching&qa_ui_fail=1";a.dataset.premiumNav="";a.textContent="QA retry";document.querySelector("#main-content").append(a);a.click();true')
    wait('!!document.querySelector("[data-request-status].error:not([hidden])")')
    snapshot('request-error-1672')
    cdp.call('Network.setBlockedURLs',{'urls':[]})
    cdp.js('document.querySelector("[data-retry-preview]").click();true')
    wait('new URLSearchParams(location.search).has("qa_ui_fail") && document.querySelector("#premium-shell").dataset.ready==="true"')
    stage='mobile all main pages'
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True})
    for module in ['dashboard']+list(modules)+['reports']:
        navigate('/dashboard' if module=='dashboard' else ('/reports' if module=='reports' else '/workspace/'+module))
        wait('document.querySelector("#premium-shell").dataset.ready==="true"')
        snapshot('mobile-'+module+'-390')
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    navigate('/workspace/not-a-module')
    wait('document.querySelector("#premium-shell").dataset.ready==="true"')
    check('missing_page_premium_404',cdp.js('!!document.querySelector(`[data-state-code="404"]`)'))
    snapshot('missing-page-1672')
    # Authorized source rejection must lead to a safe premium picker, never stale financial content.
    navigate('/context')
    cdp.js('const s=document.querySelector("[data-global-source] select[name=source_choice]");s.add(new Option("QA unavailable source","sap:2147483647"));s.value="sap:2147483647";s.form.requestSubmit();true')
    wait('location.pathname==="/context" && !!document.querySelector(".control-feedback.error,[role=alert]")')
    snapshot('source-unavailable-1672')
    stage='restricted identity'
    php("$u=App\\Models\\User::findOrFail("+str(identity['grantor_id'])+");Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();$u->update(['password'=>"+json.dumps(password)+"]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.restricted_identity_prepared','user',$u->id,$u->id);echo json_encode(true);")
    cdp.js('document.querySelector("form[action*=logout]").requestSubmit();true')
    wait('!!document.querySelector("#email")')
    cdp.js('document.querySelector("#email").value='+json.dumps('global-grantor_'+suffix+'@example.invalid')+';document.querySelector("#password").value='+json.dumps(password)+';document.querySelector("form").requestSubmit();true')
    wait('location.pathname==="/dashboard" && !!document.querySelector("[data-global-source][data-mounted=true]")')
    navigate('/workspace/administration')
    wait('document.querySelector("#premium-shell")?.dataset.ready==="true"')
    check('restricted_premium_403',cdp.js('!!document.querySelector(`[data-state-code="403"]`)'))
    check('restricted_no_administration_data',cdp.js('!document.querySelector("[data-canonical-page=administration]")'))
    snapshot('restricted-1672')
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True})
    snapshot('restricted-mobile-390')
    (OUT/'structure-comparison.json').write_text(json.dumps(structures,indent=2),encoding='utf8')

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
        cleaned = php("$u=App\\Models\\User::findOrFail(" + str(identity['user_id']) + ");App\\Models\\BankAccount::where('company_id',"+str(identity['company_id'])+")->update(['is_active'=>false]);$company=" + str(identity['company_id']) + ";foreach(App\\Models\\SapDataSource::where('company_id',$company)->get() as $s)app(App\\Services\\Sap\\SapRegistry::class)->active($u,$s->id,false);app(App\\Services\\SecurityAdministration::class)->companyActive($u,$company,false);Illuminate\\Support\\Facades\\DB::transaction(function()use($u){Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);App\\Models\\Role::whereKey(" + str(identity['role_id']) + ")->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});$grantor=App\\Models\\User::findOrFail(" + str(identity['grantor_id']) + ");Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$grantor->id)->delete();$grantor->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$grantor->id,$grantor->id,after:['is_active'=>false]);echo json_encode(!$u->fresh()->is_active && !$grantor->fresh()->is_active && app(App\\Services\\AuditTrailService::class)->verify());")
    for file in race_dir.iterdir(): file.unlink()
    race_dir.rmdir()
    result = {'scope': 'Fresh all-source UI verification, including FAROS Production and management detail; isolated QA schema; no ERP/financial approval', 'checks': CHECKS, 'summary': {s: sum(c['status'] == s for c in CHECKS) for s in ['PASS', 'FAIL']}, 'screenshots': SCREENS, 'failure': failure, 'qa_retired_and_audit_valid': cleaned, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None) and (not second_server or second_server.poll() is not None))}
    (OUT / 'browser-results.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf8')
    print(json.dumps({k: result[k] for k in ['summary', 'failure', 'qa_retired_and_audit_valid', 'processes_stopped']}))
    if failure or result['summary']['FAIL']:
        raise SystemExit(1)
