"""Scoped synthetic Testing browser evidence; never uses user's bank data."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
PHP=shutil.which('php')
OUT=ROOT/'docs/evidence/testing-single-actor/2026-11-17/browser'
OUT.mkdir(parents=True,exist_ok=True)
source=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
defs=[n for n in source.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP' or isinstance(n,ast.FunctionDef) and n.name=='php']
exec(compile(ast.Module(body=defs,type_ignores=[]),'<existing-qa-transport>','exec'),globals())
REQUESTS=[];ERRORS=[]
URL='http://127.0.0.1:8889'; checks=[]; identity=None; server=None; browser=None; failure=None
email='single-'+secrets.token_hex(6)+'@example.invalid'; password=secrets.token_hex(18)+'Qa1!'
def check(name,value):
 checks.append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
def wait(expr):
 for _ in range(160):
  try:
   if cdp.js(expr):return
  except RuntimeError:pass
  time.sleep(.05)
 raise RuntimeError('Browser readiness timeout')
def field(selector,value):
 cdp.js('(()=>{let e=document.querySelector('+json.dumps(selector)+');e.value='+json.dumps(value)+';e.dispatchEvent(new Event("input",{bubbles:true}));e.dispatchEvent(new Event("change",{bubbles:true}));return true})()')
def navigate(path,expr):
 cdp.call('Page.navigate',{'url':URL+path});wait(expr)
def screenshot(name):
 cdp.js('document.fonts.ready.then(()=>new Promise(r=>setTimeout(r,250))).then(()=>true)')
 cdp.call('Page.captureScreenshot',{'format':'png'})
 raw=cdp.call('Page.captureScreenshot',{'format':'png'})
 (OUT/(name+'.png')).write_bytes(base64.b64decode(raw['data']))
 check(name+'_no_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
try:
 with socket.socket() as probe:
  if probe.connect_ex(('127.0.0.1',8889))==0:raise RuntimeError('QA port occupied')
 code=r"""App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());Illuminate\Support\Facades\Queue::fake();$db=Illuminate\Support\Facades\DB::class;$db::beginTransaction();$admin=App\Models\User::create(['name'=>'Synthetic QA Admin','email'=>'admin-'.EMAIL,'password'=>PASSWORD]);$db::table('user_roles')->insert(['user_id'=>$admin->id,'role_id'=>App\Models\Role::where('code','system_admin')->value('id')]);$u=App\Models\User::create(['name'=>'Synthetic Single Account Tester','email'=>EMAIL,'password'=>PASSWORD]);$sec=app(App\Services\SecurityAdministration::class);$role=$sec->role($admin,['code'=>'qa_single_'.TAG,'label'=>'Synthetic Super User Testing','permissions'=>array_values(array_diff(array_keys(config('security.permissions')),['testing.workflow.single_actor']))]);$db::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>$role->id]);$company=$sec->company($admin,['company_code'=>'QASINGLE_'.strtoupper(TAG),'company_name'=>'Synthetic Testing only']);$sec->grantCompany($admin,$u->id,$company->id,true,true);$a=app(App\Services\Intake\StatementIntake::class)->account($admin,['company_id'=>$company->id,'environment'=>'Testing','bank_code'=>'QA','account_number'=>'QA00001234','currency_code'=>'IDR']);$i=app(App\Services\Intake\StatementIntake::class)->upload($u,$a->id,base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'),'synthetic-testing.csv');app(App\Services\Intake\StatementIntake::class)->scan($i->id);$i->refresh();if($i->scan_status!=='clean'){throw new RuntimeException('Real scanner not ready');}$r=app(App\Services\Parsing\StatementParsing::class)->request($u,$i->id,['request_key'=>(string)Illuminate\Support\Str::uuid()]);(new App\Jobs\ParseStatement($r->id))->handle();$s=App\Models\BankStatement::where('statement_parse_run_id',$r->id)->sole();if($s->status!=='submitted'){throw new RuntimeException('Synthetic parsing not submitted');}$db::commit();echo json_encode(['admin'=>$admin->id,'user'=>$u->id,'role'=>$role->id,'company'=>$company->id,'statement'=>$s->id]);"""
 code=code.replace('EMAIL',json.dumps(email)).replace('PASSWORD',json.dumps(password)).replace('TAG',json.dumps(secrets.token_hex(4)))
 identity=php("try {"+code+"} catch (Throwable $e) {Illuminate\\Support\\Facades\\DB::rollBack();echo json_encode(['setup_error'=>get_class($e),'reason'=>preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'WITHHELD']);}")
 if 'setup_error' in identity:
  problem=identity;identity=None;raise RuntimeError(json.dumps(problem))
 env=os.environ.copy();env['APP_ENV']='testing'
 log=open(OUT/'server.log','w',encoding='utf8')
 server=subprocess.Popen([PHP,'-S','127.0.0.1:8889','-t',str(APP/'public'),str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
 for _ in range(100):
  try:urllib.request.urlopen(URL+'/login',timeout=1);break
  except Exception:time.sleep(.1)
 profile=Path(tempfile.mkdtemp(prefix='faros-single-chrome-'))
 chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=subprocess.CREATE_NO_WINDOW)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except OSError:time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
 cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':1040,'deviceScaleFactor':1,'mobile':False})
 navigate('/login','!!document.querySelector("#email")');field('#email',email);field('#password',password)
 cdp.js('document.querySelector("form").requestSubmit();true');wait('location.pathname==="/dashboard"')
 role='/workspace/administration?tab=Roles&role_id='+str(identity['role'])
 navigate(role,'!!document.querySelector("select[name=enabled]")')
 check('initial_mode_disabled',cdp.js('document.querySelector("select[name=enabled]").value==="0"'))
 field('select[name=enabled]','1');cdp.js('document.querySelector("select[name=enabled]").form.requestSubmit();true')
 wait('document.body.innerText.includes("Pengaturan uji satu akun disimpan")');check('own_role_setting_enabled',cdp.js('document.querySelector("select[name=enabled]").value==="1"'))
 cdp.js('document.querySelector("select[name=enabled]").closest("section,article,.ui-card").scrollIntoView({block:"center"});true')
 screenshot('01-testing-role-setting')
 path='/workspace/statements?mode=operational&tab=Review%20%26%20Approval&environment=Testing&statement_id='+identity['statement']
 navigate(path,'document.body.innerText.includes("Mode uji satu akun aktif")')
 check('same_maker_review_enabled',cdp.js('!document.querySelector("form[action$=review] button").disabled'))
 check('approval_disabled_until_review',cdp.js('document.querySelector("form[action$=approve] button").disabled'))
 cdp.js('document.querySelector("form[action$=review]").scrollIntoView({block:"center"});true');screenshot('02-review-same-account')
 cdp.js('document.querySelector("form[action$=review]").requestSubmit();true')
 wait('!!document.querySelector("form[action$=approve] button")&&!document.querySelector("form[action$=approve] button").disabled')
 screenshot('03-ready-for-approval')
 cdp.js('document.querySelector("form[action$=approve]").requestSubmit();true')
 wait('document.body.innerText.includes("Tindakan tersimpan")&&document.querySelector("form[action$=approve] button").disabled')
 final=php("$s=App\\Models\\BankStatement::findOrFail("+json.dumps(identity['statement'])+");echo json_encode(['status'=>$s->status,'same_actor'=>$s->maker_id===$s->reviewer_id&&$s->maker_id===$s->approver_id,'snapshots'=>App\\Models\\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count(),'audit_valid'=>app(App\\Services\\AuditTrailService::class)->verify()]);")
 check('approved_with_same_account',final['status']=='approved' and final['same_actor']);check('one_immutable_snapshot',final['snapshots']==1);check('audit_valid',final['audit_valid'])
 screenshot('04-approved-testing')
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True});screenshot('05-mobile-testing')
except Exception as e:failure=type(e).__name__+': '+str(e)
finally:
 for process in [browser,server]:
  if process and process.poll() is None:process.terminate();process.wait(timeout=15)
 if identity:
  cleanup=php("$db=Illuminate\\Support\\Facades\\DB::class;$db::transaction(function()use($db){$uid="+str(identity['user'])+";$aid="+str(identity['admin'])+";$cid="+str(identity['company'])+";$rid="+str(identity['role'])+";App\\Models\\BankAccount::where('company_id',$cid)->update(['is_active'=>false]);App\\Models\\Company::whereKey($cid)->update(['is_active'=>false]);$db::table('user_company_access')->where('company_id',$cid)->update(['can_view'=>false,'can_approve'=>false]);$db::table('user_roles')->whereIn('user_id',[$uid,$aid])->delete();$db::table('sessions')->whereIn('user_id',[$uid,$aid])->delete();App\\Models\\User::whereIn('id',[$uid,$aid])->update(['is_active'=>false]);App\\Models\\Role::whereKey($rid)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.single_actor_retired','company',$cid,$uid,$cid,after:['is_active'=>false]);});echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());")
  checks.append({'name':'qa_retired_audit_valid','passed':cleanup})
 result={'checks':checks,'failure':failure,'synthetic':True,'processes_stopped':all(not p or p.poll() is not None for p in [browser,server])}
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps(result))
 if failure or any(not c['passed'] for c in checks):raise SystemExit(1)
