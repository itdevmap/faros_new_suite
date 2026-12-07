"""Native Chrome A–E QA. Dedicated Testing fixtures only; no live SAP/scanner bypass in web runtime."""
import ast,base64,hashlib,json,os,secrets,shutil,socket,subprocess,sys,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';MODE='shipped' if '--shipped' in sys.argv else 'accepted' if '--accepted' in sys.argv else 'complete' if '--complete' in sys.argv else 'verified' if '--verified' in sys.argv else 'review' if '--review' in sys.argv else 'final' if '--final' in sys.argv else 'delivery' if '--delivery' in sys.argv else 'first';OUT=ROOT/'docs/evidence/final-premium/2026-11-18/admin-reports-workflow';URL='http://127.0.0.1:8883';PHP=shutil.which('php')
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
 def native_click(selector):
  box=cdp.js('(()=>{let r=document.querySelector('+json.dumps(selector)+').getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2};})()')
  for event in ['mousePressed','mouseReleased']:cdp.call('Input.dispatchMouseEvent',{'type':event,'x':box['x'],'y':box['y'],'button':'left','clickCount':1})
 def login(actor,logout=False):
  if logout:cdp.js('document.querySelector(\'form[action$="/logout"]\').requestSubmit();true');wait('location.pathname==="/login"&&!!document.querySelector("#email")')
  else:cdp.call('Page.navigate',{'url':URL+'/login'});wait('!!document.querySelector("#email")')
  value('#email',fixture['actors'][actor]['email'],'input');value('#password',password,'input');cdp.js('document.querySelector("form").requestSubmit();true');wait('location.pathname==="/dashboard"&&!!document.querySelector("#premium-shell[data-ready=true]")')
 def report_url(kind='bank',extra=None):
  p={'kind':kind,'company_ids[]':[fixture['company_id']],'environment':'Testing','currency':'IDR','period_start':'2026-11-01','cutoff':fixture['cutoff'],'sla_hours':48,'ar_control':'AR_GL','ap_control':'AP_GL','as_of':fixture['as_of'],'weeks':4}|(extra or {})
  return '/reports?'+urllib.parse.urlencode(p,doseq=True)
 login('admin');stage='preserve accepted previews'
 for module,name in [(None,'01-dashboard'),('statements','02-statements'),('bank','03-bank'),('ar','04-ar'),('ap','05-ap'),('working-capital','06-wc')]:goto('/dashboard'if module is None else '/workspace/'+module);snapshot(name+'-preserved')
 check('config_admin_no_report_menu',cdp.js('!document.querySelector(\'#v3-primary-nav a[href$="/reports"]\')'))
 stage='seven admin tabs';goto('/workspace/administration')
 check('seven_admin_tabs',cdp.js('document.querySelectorAll(".control-tabs a").length')==7);snapshot('07-admin-overview',True)
 for tab in ['Menu Permissions','Action Permissions','Company Access','Pengguna','Approval Matrix','Audit Trail']:
  goto('/workspace/administration?'+urllib.parse.urlencode({'tab':tab,'role_id':fixture['role_id'],'user_id':fixture['actors']['maker']['id']}));check('admin_tab_'+tab,cdp.js('!!document.querySelector("h1")&&!document.body.innerText.includes("@include")'));snapshot('08-admin-'+tab.lower().replace(' ','-'))
 stage='native metadata confirmation';goto('/workspace/administration?'+urllib.parse.urlencode({'tab':'Roles','role_id':fixture['role_id']}))
 value('form[action$="/metadata"] input[name=label]','QA Reports Updated','input');cdp.js('setTimeout(()=>document.querySelector(\'form[action$="/metadata"]\').requestSubmit(),0);true');time.sleep(.2);cdp.call('Page.handleJavaScriptDialog',{'accept':True});wait('!!document.querySelector("#premium-shell[data-ready=true]")&&document.body.innerText.includes("QA Reports Updated")');check('native_role_label_saved',True);snapshot('09-role-updated',True)
 stage='policy draft via native form';goto('/workspace/administration?tab=Approval%20Matrix')
 form='form[action$="/approval-policies"]';value(form+' input[name=code]',fixture['role_code']+'_policy','input');value(form+' select[name=company_id]',str(fixture['company_id']));value(form+' select[name=transaction_type]','bank')
 for name,role in [('preparer','finance_staff'),('reviewer','finance_supervisor'),('approver','finance_accounting_manager')]:value(form+' select[name='+name+'_role_id]',str(fixture['stage_role_ids'][role]))
 cdp.js('setTimeout(()=>document.querySelector('+json.dumps(form)+').requestSubmit(),0);true');time.sleep(.2);cdp.call('Page.handleJavaScriptDialog',{'accept':True});wait('!!document.querySelector("#premium-shell[data-ready=true]")&&document.body.innerText.includes("Draft policy tersimpan")');check('native_policy_draft_saved',True);policy_id=cdp.js('Array.from(document.querySelectorAll("tbody tr")).find(r=>r.innerText.includes('+json.dumps(fixture['role_code']+'_policy')+')).querySelector("input[type=checkbox]").value');snapshot('10-policy-draft',True)
 login('publisher',True);goto('/workspace/administration?tab=Approval%20Matrix');cdp.js('document.querySelector(\'input[name="workflow_ids[]"][value="'+policy_id+'"]\').checked=true;setTimeout(()=>document.querySelector(\'form[action$="/publish"]\').requestSubmit(),0);true');time.sleep(.2);cdp.call('Page.handleJavaScriptDialog',{'accept':True});wait('!!document.querySelector("#premium-shell[data-ready=true]")&&document.body.innerText.includes("Versi policy dipublikasikan")');check('independent_policy_published_in_browser',True);snapshot('11-policy-published',True)
 stage='six reports and navigation';login('maker',True);probe=cdp.js('fetch('+json.dumps(URL+'/reports')+',{headers:{"X-Requested-With":"XMLHttpRequest"}}).then(async r=>{const t=await r.text();const d=new DOMParser().parseFromString(t,"text/html");return {status:r.status,path:new URL(r.url).pathname,report:!!d.querySelector("[data-report-center]"),error:d.querySelector(".control-feedback.error")?.textContent,raw:t.startsWith("{")?t.slice(0,1200):null};})');(OUT/'report-probe.json').write_text(json.dumps(probe,indent=2),encoding='utf8');native_click('#v3-primary-nav a[href$="/reports"]');wait('!!document.querySelector("[data-report-center]")&&!!document.querySelector("#premium-shell[data-ready=true]")');check('reports_opened_from_sidebar',True)
 for kind in ['bank','ar','ap','working_capital','consolidated','audit_closing']:
  goto(report_url(kind),True);check('report_tab_'+kind,cdp.js('document.querySelectorAll(".control-tabs a").length')==6);snapshot('12-report-'+kind,True)
 goto(report_url('bank'),True);origin=cdp.js('performance.timeOrigin');native_click('.control-tabs a:nth-child(2)');wait('new URL(location.href).searchParams.get("kind")==="ar"&&!!document.querySelector("#premium-shell[data-ready=true]")');check('report_partial_navigation',cdp.js('performance.timeOrigin')==origin);check('cutoff_retained_when_switching_tabs',cdp.js('document.querySelector("input[name=cutoff]").value')==fixture['cutoff'])
 stage='native capture and real exports';goto(report_url('bank'),True);cdp.js('document.querySelector(\'form[method="post"][action$="/reports"]\').requestSubmit();true');wait('location.pathname.startsWith("/reports/")&&!!document.querySelector("#premium-shell[data-ready=true]")');report_id=cdp.js('location.pathname.split("/").pop()');check('native_capture_success',cdp.js('document.body.innerText.includes("Snapshot laporan tersimpan")'));snapshot('13-report-capture',True)
 for fmt in ['xlsx','pdf']:
  click('[data-report-download][href$="/'+fmt+'"]');wait('document.querySelector("[data-report-download-status]").textContent.includes("siap diunduh")');check('download_'+fmt,cdp.js('!document.querySelector("[data-report-download][aria-busy=true]")'))
 for _ in range(80):
  if len(list(downloads.glob('*.xlsx')))==1 and len(list(downloads.glob('*.pdf')))==1:break
  time.sleep(.1)
 check('actual_xlsx_bytes',any(p.read_bytes().startswith(b'PK') for p in downloads.glob('*.xlsx')));check('actual_pdf_bytes',any(p.read_bytes().startswith(b'%PDF-')for p in downloads.glob('*.pdf')))
 cdp.call('Page.navigate',{'url':URL+'/reports/'+report_id+'/export/print'});wait('!!document.querySelector(".toolbar")');snapshot('14-print-view',True) if cdp.js('!!document.querySelector("h1")') else None
 stage='responsive reports/admin'
 for width in [1440,1024,390]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':900,'deviceScaleFactor':1,'mobile':width<600});goto(report_url('bank'),True);snapshot('15-report-'+str(width),True)
 login('admin',True)
 for width in [1672,390]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':width<600});goto('/workspace/administration?'+urllib.parse.urlencode({'tab':'Roles','role_id':fixture['role_id']}));snapshot('16-role-'+str(width),True)
 stage='bank only role and backend denials';login('reader',True);goto(report_url('bank'),True);check('bank_only_one_report_tab',cdp.js('document.querySelectorAll(".control-tabs a").length')==1);check('bank_only_has_no_ar_tab',cdp.js('!document.querySelector(".control-tabs").innerText.includes("Laporan AR")'))
 for path in ['/reports?kind=ar','/reports/'+report_id+'/export/xlsx','/dashboard?mode=operational']:
  check('server_denied_'+path.split('?')[0],cdp.js('fetch('+json.dumps(URL+path)+').then(r=>r.status)')==403)
 goto(report_url('bank',{'environment':'Production','ar_control':'','ap_control':''}),True);snapshot('17-empty-production',True);check('empty_production_honest',cdp.js('document.body.innerText.includes("Belum tersedia")&&document.body.innerText.includes("Belum ada data")'))
 cookies=cdp.call('Network.getCookies',{'urls':[URL]})['cookies'];cookie='; '.join(x['name']+'='+x['value'] for x in cookies)
 try:status=urllib.request.urlopen(urllib.request.Request(URL+'/reports',data=b'kind=bank',headers={'Cookie':cookie,'Content-Type':'application/x-www-form-urlencoded'})).status
 except urllib.error.HTTPError as e:status=e.code
 check('missing_csrf_refused',status==419)
 check('no_external_requests',not[u for u in REQUESTS if u.startswith(('http:','https:'))and not u.startswith(URL+'/')]);check('no_javascript_exceptions',not ERRORS)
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
