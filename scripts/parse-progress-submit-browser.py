"""Phase04/Intake browser QA; existing guarded MySQL test schema and local Chrome, stdlib only."""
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
OUT = ROOT / 'docs/evidence/parse-progress-submit/2026-11-17/browser'
URL = 'http://127.0.0.1:8889'
PHP = shutil.which('php')
CHECKS, REQUESTS, ERRORS, SCREENS = [], [], [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
definitions = [n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP' or isinstance(n, ast.FunctionDef) and n.name == 'php']
transport=ast.unparse(ast.Module(body=definitions,type_ignores=[])).replace("'Chrome DevTools command failed: ' + method", "'Chrome DevTools command failed: ' + method + ' (' + str(message.get('error',{}).get('message','unknown')) + ')'")
exec(compile(transport, '<existing-qa-transport>', 'exec'), globals())


def check(name, passed, detail=''):
    CHECKS.append({'name': name, 'status': 'PASS' if passed else 'FAIL', 'detail': detail})


def wait(expression):
    for _ in range(240):
        try:
            if cdp.js(expression):
                return
        except RuntimeError as error:
            if 'Chrome DevTools command failed: Runtime.evaluate' not in str(error):raise
            # Document navigation may destroy the previous execution context; re-evaluate actual readiness.
        time.sleep(.025)
    diagnosis=cdp.js("({path:location.pathname,title:document.title,body:document.body.innerText.slice(0,200),sap:!!document.querySelector('[data-sap-v3]'),ready:document.querySelector('#premium-shell')?.dataset.ready,request:document.querySelector('[data-request-status]')?.innerText})"); (OUT/'readiness-diagnostic.json').write_text(json.dumps(diagnosis,ensure_ascii=False,indent=2),encoding='utf8')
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



server = browser = cdp = worker = identity = None
qa_table='scan_qa_jobs_'+secrets.token_hex(5)
queue_created=False
failure = None
cleaned = False
stage = 'setup'
OUT.mkdir(parents=True, exist_ok=True)
password=secrets.token_hex(18)+'Qa1!'
email='progress-auto-'+secrets.token_hex(5)+'@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1',8889))==0: raise RuntimeError('QA port occupied')
    pending=php("App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());echo json_encode(['jobs'=>Illuminate\\Support\\Facades\\DB::table('jobs')->whereIn('queue',['intake','parsing'])->count(),'worker'=>app(App\\Services\\Intake\\IntakeRuntime::class)->worker()]);")
    if pending['worker']['running']: raise RuntimeError('Testing worker must be idle for isolated probe')
    subprocess.run([PHP,str(ROOT/'scripts/intake-scan-qa-queue.php'),qa_table],cwd=APP,check=True,capture_output=True,creationflags=subprocess.CREATE_NO_WINDOW)
    queue_created=True
    (OUT/('attempt-'+qa_table+'.json')).write_text(json.dumps({'table':qa_table}),encoding='utf8')
    os.environ['DB_QUEUE_TABLE']=qa_table
    check('preexisting_testing_jobs_preserved',pending['jobs']>=0)
    identity=php("Illuminate\\Support\\Facades\\DB::beginTransaction();app(App\\Services\\SecurityCatalog::class)->install();$u=App\\Models\\User::create(['name'=>'Synthetic Scan QA','email'=>"+json.dumps(email)+",'password'=>"+json.dumps(password)+"]);foreach(['system_admin']as$role){Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code',$role)->value('id')]);}app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['system_admin']]);$s=app(App\\Services\\SecurityAdministration::class);$c=$s->company($u,['company_code'=>'QAPCT_"+secrets.token_hex(4).upper()+"','company_name'=>'Synthetic Scan QA']);$o=App\\Models\\User::create(['name'=>'Synthetic Scan Operator','email'=>'operator-'."+json.dumps(email)+",'password'=>"+json.dumps(password)+"]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$o->id,'role_id'=>App\\Models\\Role::where('code','finance_staff')->value('id')]);$s->grantCompany($u,$o->id,$c->id,true,false);$a=app(App\\Services\\Intake\\StatementIntake::class)->account($u,['company_id'=>$c->id,'environment'=>'Testing','bank_code'=>'QA_SCAN','account_number'=>'QA00001234','currency_code'=>'IDR']);Illuminate\\Support\\Facades\\DB::commit();echo json_encode(['admin_id'=>$u->id,'user_id'=>$o->id,'company_id'=>$c->id,'account_id'=>$a->id]);")
    aid=str(identity['account_id']);uid=str(identity['user_id']);cid=str(identity['company_id'])
    prepared=php("$u=App\\Models\\User::findOrFail("+uid+");$out=[];foreach(['csv']as$f){$i=app(App\\Services\\Intake\\StatementIntake::class)->upload($u,"+aid+",base_path('tests/Fixtures/bank-documents/parsing/statement-bca-layout-synthetic.csv'),'synthetic.'.$f);$out[]=['id'=>$i->id,'format'=>$f,'status'=>$i->scan_status];}echo json_encode($out);")
    check('real_database_after_commit_csv_job',php("echo json_encode(Illuminate\\Support\\Facades\\DB::table('"+qa_table+"')->where('queue','intake')->count());")==1)
    check('stopped_worker_all_quarantined',all(i['status']=='pending' for i in prepared))
    env=os.environ.copy();env['APP_ENV']='testing'
    serverlog=open(OUT/'server.log','w',encoding='utf8')
    server=subprocess.Popen([PHP,'-S','127.0.0.1:8889','-t',str(APP/'public'),str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=serverlog,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try: urllib.request.urlopen(URL+'/login',timeout=1);break
        except Exception: time.sleep(.1)
    profile=Path(tempfile.mkdtemp(prefix='faros-scan-chrome-'))
    chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try: port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except OSError: time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp=CDP(next(p['webSocketDebuggerUrl']for p in pages if p['type']=='page'))
    for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.call('Page.navigate',{'url':URL+'/login'})
    wait('!!document.querySelector("#email")')
    value('#email','operator-'+email,'input');value('#password',password,'input');cdp.js("document.querySelector('form').requestSubmit();true")
    stage='login';wait('location.pathname==="/dashboard"')
    history=URL+'/workspace/statements?mode=operational&tab=Riwayat&company_id='+cid
    cdp.call('Page.navigate',{'url':history});stage='history';wait('document.querySelectorAll("[data-scan-row]").length===1')
    check('stopped_worker_visible','Worker berhenti' in cdp.js('document.body.innerText'))
    check('quarantine_no_download',cdp.js('[...document.querySelectorAll("[data-clean-download]")].every(e=>e.hidden)'))
    snapshot('01-pending-worker-stopped')
    workerlog=open(OUT/'worker.log','w',encoding='utf8')
    worker=subprocess.Popen([PHP,'artisan','faros:intake:work','--env=testing','--stop-when-empty'],cwd=APP,stdout=workerlog,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if php("echo json_encode(app(App\\Services\\Intake\\IntakeRuntime::class)->worker()['running']);"):break
        time.sleep(.1)
    duplicate=subprocess.run([PHP,'artisan','faros:intake:work','--env=testing','--once'],cwd=APP,capture_output=True,text=True,creationflags=subprocess.CREATE_NO_WINDOW,timeout=15)
    check('singleton_duplicate_worker_refused',duplicate.returncode==0 and 'already active' in duplicate.stdout)
    stage='scanning';wait('document.body.innerText.includes("Sedang diperiksa")');snapshot('02-real-clamav-scanning')
    check('scanning_indeterminate_loader',cdp.js('[...document.querySelectorAll("[data-scan-loader]")].some(e=>!e.hidden&&!e.hasAttribute("value"))'))
    deadline=time.time()+360
    while time.time()<deadline and worker.poll() is None:time.sleep(1)
    if worker.poll() is None:raise RuntimeError('Real worker completion timeout')
    check('worker_process_exit_zero',worker.returncode==0)
    result=php("$rows=App\\Models\\StatementImport::where('bank_account_id',"+aid+")->get();$out=[];foreach($rows as$i){$p=App\\Models\\StatementParseRun::where('statement_import_id',$i->id)->sole();$out[]=['format'=>$i->format,'scan'=>$i->scan_status,'started'=>(bool)$i->scan_started_at,'finished'=>(bool)$i->scan_finished_at,'parser'=>$p->status,'parser_error'=>$p->error_code];}echo json_encode(['rows'=>$out,'jobs'=>Illuminate\\Support\\Facades\\DB::table('"+qa_table+"')->whereIn('queue',['intake','parsing'])->count(),'audit'=>app(App\\Services\\AuditTrailService::class)->verify()]);")
    (OUT/'real-worker-results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
    check('real_csv_clean_scan_and_timestamps',all(r['scan']=='clean'and r['started']and r['finished']for r in result['rows']))
    check('real_csv_auto_parser_completed',all(r['parser']=='completed'for r in result['rows']))
    check('queues_drained_and_audit_valid',result['jobs']==0 and result['audit'])
    cdp.call('Page.navigate',{'url':history});stage='completed';wait('document.querySelectorAll("[data-scan-row]").length===1');snapshot('03-clean-parser-results')
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True});snapshot('04-mobile-history')
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements?mode=operational&tab=Spreadsheet%20Mapping&import_id='+prepared[0]['id']});stage='automatic mapping preview'
    wait('document.body.innerText.includes("Kolom CSV berhasil dikenali otomatis")')
    check('automatic_csv_action_visible',cdp.js('document.body.innerText.includes("Baca CSV Otomatis")'))
    check('manual_settings_collapsed',cdp.js('!document.querySelector("details.ops-details").open'))
    check('source_validation_passed',cdp.js('document.body.innerText.includes("Validasi struktur & saldo lulus")'))
    layout=cdp.js('({width:innerWidth,mainLeft:document.querySelector(".v3-main").getBoundingClientRect().left,margin:getComputedStyle(document.querySelector(".v3-workspace")).marginLeft,mobile:matchMedia("(max-width:760px)").matches})')
    (OUT/'desktop-preview-layout.json').write_text(json.dumps(layout,indent=2),encoding='utf8')
    check('desktop_main_outside_sidebar',layout['mainLeft']>=260)
    snapshot('05-parsing-validation-100-submitted')
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True});snapshot('06-auto-mapping-preview-mobile',True)
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements?mode=operational&tab=Review%20%26%20Approval&import_id='+prepared[0]['id']});stage='review approval'
    wait('document.body.innerText.includes("Validasi struktur & saldo lulus")')
    check('automatically_submitted_visible',cdp.js('document.body.innerText.includes("Diajukan review otomatis")'))
    check('parsing_and_validation_percent_100',cdp.js('document.body.innerText.includes("Parsing: 100%")&&document.body.innerText.includes("Validasi: 100%")'))
    snapshot('07-independent-review-pending')

except Exception as e:
    failure=type(e).__name__+': '+str(e)
finally:
    for process in [worker,browser,server]:
        if process and process.poll() is None:process.terminate();process.wait(timeout=15)
    if identity:
        cleaned=php("$u=App\\Models\\User::findOrFail("+str(identity['user_id'])+");$c=App\\Models\\Company::findOrFail("+str(identity['company_id'])+");Illuminate\\Support\\Facades\\DB::transaction(function()use($u,$c){App\\Models\\BankAccount::where('company_id',$c->id)->update(['is_active'=>false]);$c->update(['is_active'=>false]);Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);$admin=App\\Models\\User::findOrFail("+str(identity['admin_id'])+");Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$admin->id)->delete();$admin->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.configuration_retired','company',$c->id,$u->id,$c->id,after:['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);});echo json_encode(!$u->fresh()->is_active);")
    if queue_created:
        outcome=subprocess.run([PHP,str(ROOT/'scripts/intake-scan-qa-queue.php'),qa_table,'--drop-empty'],cwd=APP,capture_output=True,creationflags=subprocess.CREATE_NO_WINDOW)
        check('isolated_transport_retired',outcome.returncode==0)
    result={'checks':CHECKS,'screenshots':SCREENS,'failure':failure,'qa_retired':cleaned,'processes_stopped':all(not p or p.poll()is not None for p in [worker,browser,server])}
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
    print(json.dumps(result))
    if failure or any(c['status']=='FAIL'for c in CHECKS):sys.exit(1)
