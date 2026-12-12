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
MODE = 'before' if '--baseline' in sys.argv else 'first' if '--first' in sys.argv else 'review' if '--review' in sys.argv else 'final-reviewed'
OUT = ROOT / 'docs/evidence/phase-05/2026-11-17/browser' / MODE
URL = 'http://127.0.0.1:8881'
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
    diagnosis=cdp.js("({path:location.pathname,title:document.title,body:document.body.innerText.slice(400,3800),query:location.search,image:document.querySelector('[data-private-pdf-image]')?.outerHTML,sap:!!document.querySelector('[data-sap-v3]'),ready:document.querySelector('#premium-shell')?.dataset.ready,request:document.querySelector('[data-request-status]')?.innerText})"); (OUT/'readiness-diagnostic.json').write_text(json.dumps(diagnosis,ensure_ascii=False,indent=2),encoding='utf8')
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
email = 'phase05-'+secrets.token_hex(5)+'@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8881)) == 0:
            raise RuntimeError('QA port occupied; user server will not be reused/stopped.')
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
    if not chrome.exists():
        raise RuntimeError('Existing Chrome required.')
    php("app(App\\Services\\SecurityCatalog::class)->install();if(App\\Models\\User::where('email','" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'UI Reviewer','email'=>'" + email + "','password'=>" + json.dumps(password) + "]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','system_admin')->value('id')]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['system_admin']]);echo json_encode(['created'=>true]);")
    created = True
    fixture=php("$u=App\\Models\\User::where('email','"+email+"')->sole();$s=app(App\\Services\\SecurityAdministration::class);$c=$s->company($u,['company_code'=>'QA5_"+secrets.token_hex(4).upper()+"','company_name'=>'Synthetic browser intake']);$a=app(App\\Services\\Intake\\StatementIntake::class)->account($u,['company_id'=>$c->id,'environment'=>'Testing','bank_code'=>'QA_BROWSER','account_number'=>'QA00001234','currency_code'=>'IDR']);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','finance_staff')->value('id')]);$s->grantCompany($u,$u->id,$c->id,true,false);echo json_encode(['company_id'=>$c->id,'account_id'=>$a->id]);")

    actors=[]
    for role in ['accounting_supervisor','finance_accounting_manager']:
        actor_email='phase05-'+secrets.token_hex(5)+'@example.invalid'
        php("$u=App\\Models\\User::create(['name'=>'QA independent reviewer','email'=>'"+actor_email+"','password'=>"+json.dumps(password)+"]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','"+role+"')->value('id')]);$admin=App\\Models\\User::where('email','"+email+"')->sole();app(App\\Services\\SecurityAdministration::class)->grantCompany($admin,$u->id,"+str(fixture['company_id'])+",true,"+('true' if role=='finance_accounting_manager' else 'false')+");app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['"+role+"']]);echo json_encode(true);")
        actors.append(actor_email)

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
    stage='actual scanned PDF upload'
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements?mode=operational&tab=Upload%20Manual'})
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
    value('[data-ops-upload] select[name=bank_account_id]',str(fixture['account_id']))
    node=cdp.call('DOM.getDocument')['root']['nodeId'];fileNode=cdp.call('DOM.querySelector',{'nodeId':node,'selector':'[data-ops-upload] input[type=file]'})['nodeId']
    cdp.call('DOM.setFileInputFiles',{'nodeId':fileNode,'files':[str(APP/'tests/Fixtures/bank-documents/parsing/statement-scan.pdf')]})
    click('[data-ops-upload] button[type=submit]')
    wait('!!document.querySelector("[data-upload-feedback] a") && !document.querySelector("[data-ops-upload] button").disabled')
    info=php("$i=App\\Models\\StatementImport::where('bank_account_id',"+str(fixture['account_id'])+")->sole();echo json_encode(['id'=>$i->id,'status'=>$i->status]);")
    check('actual_upload_quarantined',info['status']=='quarantined')
    # This binding exists only in this isolated QA CLI, checks exact known fixture bytes,
    # records its synthetic contract, and never changes runtime scanner configuration.
    stage='explicit isolated scanner contract fixture'
    php("if(!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing')exit(1);$i=App\\Models\\StatementImport::findOrFail('"+info['id']+"');if($i->checksum!==hash_file('sha256',base_path('tests/Fixtures/bank-documents/parsing/statement-scan.pdf')))exit(2);app()->instance(App\\Services\\Intake\\MalwareScanner::class,new class extends App\\Services\\Intake\\MalwareScanner {public function scan(string $path):string{if(hash_file('sha256',$path)!==hash_file('sha256',base_path('tests/Fixtures/bank-documents/parsing/statement-scan.pdf')))throw new DomainException('QA_FIXTURE_MISMATCH');return 'clean';}});app(App\\Services\\AuditTrailService::class)->append('qa','qa.scanner_contract','statement_import',$i->id,$i->actor_id,$i->company_id,after:['reason_code'=>'SYNTHETIC_TEST_ONLY','checksum'=>$i->checksum]);app(App\\Services\\Intake\\StatementIntake::class)->scan($i->id);echo json_encode(true);")
    source_url=URL+'/workspace/statements?mode=operational&tab=PDF%20OCR%20Review&environment=Testing&import_id='+info['id']
    cdp.call('Page.navigate',{'url':source_url})
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.querySelector("[data-private-pdf-image]")?.naturalWidth>0')
    snapshot('07-original-private-pdf')
    check('real_source_image',cdp.js('document.querySelector("[data-private-pdf-image]").naturalWidth>100'))
    cdp.js("document.querySelector('form[action$=\"/request\"]').requestSubmit();true")
    wait('document.body.innerText.includes("Parsing telah mengantre") && !!document.querySelector("[data-operations-v3][data-ready=true]")')
    snapshot('08-parser-queued')
    stage='native Windows OCR execution'
    parsed=php("$r=App\\Models\\StatementParseRun::where('statement_import_id','"+info['id']+"')->sole();app(App\\Services\\Parsing\\StatementParsing::class)->execute($r->id);$r->refresh();$s=App\\Models\\BankStatement::where('statement_parse_run_id',$r->id)->first();echo json_encode(['run_status'=>$r->status,'error_code'=>$r->error_code,'engine'=>$r->engine,'id'=>$s?->id,'rows'=>$s?count($s->normalized_rows):0]);")
    check('actual_native_ocr_completed',parsed['run_status']=='completed' and parsed['engine']=='windows_ocr' and parsed['rows']==2,parsed)
    if not parsed['id']:raise RuntimeError('Native OCR did not create statement')
    review_url=URL+'/workspace/statements?mode=operational&tab=Review%20%26%20Approval&environment=Testing&statement_id='+parsed['id']
    cdp.call('Page.navigate',{'url':review_url})
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.querySelector("[data-private-pdf-image]")?.naturalWidth>0')
    check('synthetic_warning_present',cdp.js('document.body.innerText.includes("SKENARIO SINTETIS TESTING")'))
    check('confidence_not_invented',cdp.js('document.body.innerText.includes("Tidak tersedia · review independen wajib")'))
    snapshot('09-ocr-review-source-checks',True)
    stage='correction of actual OCR reference ambiguity'
    # Reading source image shows REF01; native OCR commonly reads REFOI. Correct transcription only.
    cdp.js("document.querySelector('form[action$=\"/correct\"]').closest('details').open=true;true")
    value('form[action$="/correct"] input[name="changes[0][reference]"]','REF01','input')
    cdp.js("document.querySelector('form[action$=\"/correct\"]').requestSubmit();true")
    wait('document.body.innerText.includes("Tindakan tersimpan") && !!document.querySelector("[data-operations-v3][data-ready=true]")')
    check('maker_cannot_review_or_approve',cdp.js("document.querySelector('form[action$=\"/review\"] button').disabled && document.querySelector('form[action$=\"/approve\"] button').disabled"))
    snapshot('10-correction-saved')
    cdp.js("document.querySelector('form[action$=\"/submit\"]').requestSubmit();true")
    wait('document.body.innerText.includes("Tindakan tersimpan") && !!document.querySelector("[data-operations-v3][data-ready=true]") && [...document.forms].find(f=>f.action.endsWith("/submit"))?.querySelector("button")?.disabled')
    snapshot('11-submitted-independent-review')
    for actor_email,action,name in [(actors[0],'review','12-independent-review'),(actors[1],'approve','13-independent-approval')]:
        stage=action
        cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true")
        wait('location.pathname==="/login" && !!document.querySelector("#email")')
        value('#email',actor_email,'input');value('#password',password,'input');cdp.js("document.querySelector('form').requestSubmit();true")
        wait('location.pathname==="/dashboard"')
        cdp.call('Page.navigate',{'url':review_url})
        wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
        check(action+'_enabled_only_for_independent_actor',not cdp.js('document.querySelector('+json.dumps('form[action$="/'+action+'"] button')+').disabled'))
        snapshot(name+'-before')
        cdp.js('document.querySelector('+json.dumps('form[action$="/'+action+'"]')+').requestSubmit();true')
        wait('document.body.innerText.includes("Tindakan tersimpan") && !!document.querySelector("[data-operations-v3][data-ready=true]")')
        snapshot(name+'-saved')
    result=php("$s=App\\Models\\BankStatement::findOrFail('"+parsed['id']+"');echo json_encode(['status'=>$s->status,'snapshots'=>App\\Models\\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count(),'transactions'=>App\\Models\\BankTransaction::where('bank_account_id',$s->bank_account_id)->count(),'corrections'=>App\\Models\\StatementCorrection::where('bank_statement_id',$s->id)->count(),'distinct_actors'=>count(array_unique([$s->maker_id,$s->reviewer_id,$s->approver_id]))]);")
    check('real_mysql_approval_snapshot',result=={'status':'approved','snapshots':1,'transactions':2,'corrections':1,'distinct_actors':3},result)
    for width,height in [(1440,900),(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});snapshot('14-review-'+str(width),True)
    check('audit_valid',php("echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());"))
except Exception as error:
    if cdp:
        try:snapshot('failure-state',True)
        except Exception:pass
    failure = {'stage': stage, 'error': type(error).__name__ + ': ' + str(error)}
finally:
    if cdp:
        check('no_js_runtime_errors', not ERRORS, ERRORS)
        check('no_external_requests', all(u.startswith(URL + '/') or u.startswith('blob:'+URL+'/') or u.startswith('chrome-extension:') or u.startswith('data:image/svg+xml;base64,') or u=='about:blank' for u in REQUESTS))
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server:
        server.terminate();server.wait(timeout=10);log.close()
    if created:
        for actor_email in locals().get('actors',[]):
            php("$u=App\\Models\\User::where('email','"+actor_email+"')->sole();Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);echo json_encode(true);")
        cleaned = php("$u=App\\Models\\User::where('email','__QA_EMAIL__')->first();if($u){Illuminate\\Support\\Facades\\DB::transaction(function()use($u){$ids=Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->pluck('company_id');foreach($ids as $companyId){$c=App\\Models\\Company::whereKey($companyId)->where('company_code','like','QA5_%')->firstOrFail();$count=Illuminate\\Support\\Facades\\DB::table('bank_accounts')->where('company_id',$companyId)->where('bank_code','QA_BROWSER')->update(['is_active'=>false]);$c->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.configuration_retired','company',$companyId,$u->id,$companyId,after:['is_active'=>false,'counts'=>['accounts'=>$count]]);}Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false,'role_codes'=>[]]);});}echo json_encode(['retired'=>$u&&!$u->fresh()->is_active]);".replace('__QA_EMAIL__',email))['retired']
    result = {'scope':'Phase05/Parsing','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)),'qa_identity_retired':cleaned}
    (OUT / 'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
    print(json.dumps({k:result[k] for k in ['mode','summary','failure','processes_stopped','qa_identity_retired']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
