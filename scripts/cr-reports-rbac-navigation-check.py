"""Native Chrome A–E QA. Dedicated Testing fixtures only; no live SAP/scanner bypass in web runtime."""
import ast,base64,hashlib,json,os,secrets,shutil,socket,subprocess,sys,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';MODE='final' if '--final' in sys.argv else 'delivery' if '--delivery' in sys.argv else 'first';OUT=ROOT/'docs/evidence/cr-reports-rbac/2026-11-17/browser'/'navigation';URL='http://127.0.0.1:8883';PHP=shutil.which('php')
CHECKS,REQUESTS,ERRORS,SCREENS=[],[],[],[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef)and n.name=='CDP' or isinstance(n,ast.FunctionDef)and n.name=='php'];exec(compile(ast.unparse(ast.Module(body=nodes,type_ignores=[])),'<existing-transport>','exec'),globals())
tree=ast.parse((ROOT/'scripts/phase09-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,ast.FunctionDef)and n.name in ['check','wait','click','value','snapshot']];exec(compile(ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('range(240)', 'range(1200)'),' <existing-helpers>','exec'),globals())
server=browser=cdp=None;created=cleaned=False;failure=None;stage='setup';OUT.mkdir(parents=True,exist_ok=True);password=secrets.token_hex(18)+'Qa1!'
try:
 with socket.socket() as probe:
  if probe.connect_ex(('127.0.0.1',8883))==0:raise RuntimeError('Own QA port occupied; no existing process will be stopped.')
 fixture=php("$seed=require '../scripts/qa-finance-fixture.php';$f=$seed->seedCash("+json.dumps(password)+");$admin=App\\Models\\User::findOrFail($f['actors']['admin']['id']);$svc=app(App\\Services\\SecurityAdministration::class);$codes=array_values(array_filter(array_keys(config('security.permissions')),fn($c)=>str_starts_with($c,'reports.')));$codes[]='working_capital.export';$code='qa_cr_'.strtolower(bin2hex(random_bytes(4)));$role=$svc->role($admin,['code'=>$code,'label'=>'QA Report Reader and Export','description'=>'Synthetic Testing only','permissions'=>$codes]);foreach(['maker','approver'] as $a){$svc->assignRole($admin,$f['actors'][$a]['id'],$role->id,true);} $reader=$svc->user($admin,['name'=>'QA Bank Reader','email'=>$code.'-reader@example.invalid','password'=>"+json.dumps(password)+"]);$bankRole=$svc->role($admin,['code'=>$code.'_bank','label'=>'QA Bank Only','permissions'=>array_merge(app(App\\Services\\Reporting\\ReportRegistry::class)->rights('bank'),['reports.capture'])]);$svc->assignRole($admin,$reader->id,$bankRole->id,true);$svc->grantCompany($admin,$reader->id,$f['company_id'],true,false);$publisher=$svc->user($admin,['name'=>'QA Policy Publisher','email'=>$code.'-publisher@example.invalid','password'=>"+json.dumps(password)+"]);$svc->assignRole($admin,$publisher->id,App\\Models\\Role::where('code','system_admin')->value('id'),true);$f['actors']['reader']=['id'=>$reader->id,'email'=>$reader->email];$f['actors']['publisher']=['id'=>$publisher->id,'email'=>$publisher->email];$f['role_id']=$role->id;$f['bank_role_id']=$bankRole->id;$f['role_code']=$code;$f['stage_role_ids']=App\\Models\\Role::whereIn('code',['finance_staff','finance_supervisor','finance_accounting_manager'])->pluck('id','code')->all();echo json_encode($f);");created=True
 env=os.environ.copy();env['APP_ENV']='testing';env['APP_URL']=URL;env['FAROS_SAP_LOCAL_CURRENCIES_JSON']=json.dumps({str(fixture['source_id']):'IDR',str(fixture['peer_source_id']):'IDR'})
 log=open(OUT/'server.log','w',encoding='utf8');server=subprocess.Popen([PHP,'-S','127.0.0.1:8883','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
 for _ in range(100):
  try:urllib.request.urlopen(URL+'/up');break
  except Exception:time.sleep(.1)
 profile=Path(tempfile.mkdtemp(prefix='faros-cr-browser-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=subprocess.CREATE_NO_WINDOW)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except Exception:time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl']for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.call('Emulation.setEmulatedMedia',{'features':[{'name':'prefers-reduced-motion','value':'reduce'}]})
 downloads=OUT/'downloads';downloads.mkdir(exist_ok=True);cdp.call('Browser.setDownloadBehavior',{'behavior':'allow','downloadPath':str(downloads.resolve())})
 def goto(path,report=False):
  cdp.call('Page.navigate',{'url':URL+path});wait('!!document.querySelector("#premium-shell[data-ready=true]")'+('&&!!document.querySelector("[data-report-center]")'if report else ''))
 def login(actor,logout=False):
  if logout:cdp.js('document.querySelector(\'form[action$="/logout"]\').requestSubmit();true');wait('location.pathname==="/login"&&!!document.querySelector("#email")')
  else:cdp.call('Page.navigate',{'url':URL+'/login'});wait('!!document.querySelector("#email")')
  value('#email',fixture['actors'][actor]['email'],'input');value('#password',password,'input');cdp.js('document.querySelector("form").requestSubmit();true');wait('location.pathname==="/dashboard"&&!!document.querySelector("#premium-shell[data-ready=true]")')
 def report_url(kind='bank',extra=None):
  p={'kind':kind,'company_ids[]':[fixture['company_id']],'environment':'Testing','currency':'IDR','period_start':'2026-11-01','cutoff':fixture['cutoff'],'sla_hours':48,'ar_control':'AR_GL','ap_control':'AP_GL','as_of':fixture['as_of'],'weeks':4}|(extra or {})
  return '/reports?'+urllib.parse.urlencode(p,doseq=True)
 stage='native sidebar navigation';login('maker')
 before=cdp.js('(()=>{window.__qaErrors=[];window.addEventListener("error",e=>window.__qaErrors.push(e.message));window.__qaClicks=[];document.addEventListener("click",e=>window.__qaClicks.push({tag:e.target.tagName,button:e.button,defaultPrevented:e.defaultPrevented}),true);let a=document.querySelector(\'#v3-primary-nav a[href$="/reports"]\');let r=a.getBoundingClientRect();return {href:a.href,html:a.outerHTML,inert:document.querySelector("#v3-sidebar").inert,toast:!!document.querySelector("[data-preview-toast]"),x:r.x+r.width/2,y:r.y+r.height/2};})()')
 (OUT/'before.json').write_text(json.dumps(before,indent=2),encoding='utf8')
 cdp.call('Input.dispatchMouseEvent',{'type':'mousePressed','x':before['x'],'y':before['y'],'button':'left','clickCount':1})
 cdp.call('Input.dispatchMouseEvent',{'type':'mouseReleased','x':before['x'],'y':before['y'],'button':'left','clickCount':1})
 time.sleep(1)
 after=cdp.js('({path:location.pathname,errors:window.__qaErrors,clicks:window.__qaClicks,request:document.querySelector("[data-request-status]")?.textContent,ready:document.querySelector("#premium-shell")?.dataset.ready,report:!!document.querySelector("[data-report-center]")})')
 (OUT/'after.json').write_text(json.dumps(after,indent=2),encoding='utf8')
 wait('location.pathname==="/reports"&&!!document.querySelector("#premium-shell[data-ready=true]")')
 snapshot('report-sidebar',True);check('native_sidebar_navigation',True)

except Exception as e:
 failure={'stage':stage,'error':type(e).__name__}
 if cdp:
  try:snapshot('failure',True)
  except Exception:pass
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=8)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=8)
 if server:server.terminate();server.wait(timeout=8);log.close()
 if created:
  try:
   ids=[a['id']for a in fixture['actors'].values()];companies=fixture['company_ids'];roles=[fixture['role_id'],fixture['bank_role_id']]
   cleaned=php("$ids="+json.dumps(ids)+";$companies="+json.dumps(companies)+";$roles="+json.dumps(roles)+";Illuminate\\Support\\Facades\\DB::transaction(function()use($ids,$companies,$roles){foreach($companies as $id){$c=App\\Models\\Company::findOrFail($id);if(!str_starts_with($c->company_code,'QAF_'))throw new RuntimeException('QA_SCOPE_REQUIRED');App\\Models\\BankAccount::where('company_id',$id)->update(['is_active'=>false]);App\\Models\\SapDataSource::where('company_id',$id)->update(['is_active'=>false]);$c->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.cr_scope_retired','company',$id,companyId:$id,after:['is_active'=>false]);}foreach($ids as $id){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$id)->delete();Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$id)->delete();App\\Models\\User::findOrFail($id)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.cr_actor_retired','user',$id,$id,after:['is_active'=>false]);}foreach($roles as $id){$r=App\\Models\\Role::findOrFail($id);if(!str_starts_with($r->code,'qa_cr_')||$r->is_system)throw new RuntimeException('QA_ROLE_REQUIRED');$r->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.cr_role_retired','role',$id,after:['is_active'=>false]);}});echo json_encode(true);")
  except Exception as e:failure=failure or {'stage':'cleanup','error':type(e).__name__}
 result={'scope':'CR A-E native Testing browser','checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS)for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'own_processes_stopped':bool((not browser or browser.poll()is not None)and(not server or server.poll()is not None)),'qa_scopes_retired':cleaned}
 (OUT/'browser-results.json').write_text(json.dumps(result,indent=2,ensure_ascii=False),encoding='utf8');print(json.dumps({k:result[k]for k in ['summary','failure','own_processes_stopped','qa_scopes_retired']}))
 if failure or result['summary']['FAIL']:raise SystemExit(1)
