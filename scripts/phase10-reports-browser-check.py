"""Phase10 native Chrome QA. Testing fixtures only; retain history and retire owned QA scopes."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,sys,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';MODE='delivery' if '--delivery' in sys.argv else 'verified' if '--verified' in sys.argv else 'first';OUT=ROOT/'docs/evidence/phase-10/2026-11-17/browser'/MODE;URL='http://127.0.0.1:8881';PHP=shutil.which('php')
CHECKS,REQUESTS,ERRORS,SCREENS=[],[],[],[]
src=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
defs=[n for n in src.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP' or isinstance(n,ast.FunctionDef) and n.name=='php']
exec(compile(ast.unparse(ast.Module(body=defs,type_ignores=[])),'<existing-cdp>','exec'),globals())
src=ast.parse((ROOT/'scripts/phase09-browser-check.py').read_text(encoding='utf8'));defs=[n for n in src.body if isinstance(n,ast.FunctionDef) and n.name in ['check','wait','click','value','snapshot']]
exec(compile(ast.unparse(ast.Module(body=defs,type_ignores=[])),'<existing-qa-helpers>','exec'),globals())
server=browser=cdp=None;created=cleaned=False;failure=cleanup_failure=None;stage='setup';OUT.mkdir(parents=True,exist_ok=True);password=secrets.token_hex(18)+'Qa1!'
try:
 with socket.socket() as probe:
  if probe.connect_ex(('127.0.0.1',8881))==0:raise RuntimeError('Own QA port occupied; existing server preserved.')
 fixture=php("$fixture=require '../scripts/qa-finance-fixture.php';echo json_encode($fixture->seedCash("+json.dumps(password)+"));");created=True
 env=os.environ.copy();env['APP_ENV']='testing';env['APP_URL']=URL;env['FAROS_SAP_LOCAL_CURRENCIES_JSON']=json.dumps({str(fixture['source_id']):'IDR',str(fixture['peer_source_id']):'IDR'})
 log=open(OUT/'server.log','w',encoding='utf8');server=subprocess.Popen([PHP,'-S','127.0.0.1:8881','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
 for _ in range(100):
  try:urllib.request.urlopen(URL+'/up');break
  except Exception:time.sleep(.1)
 profile=Path(tempfile.mkdtemp(prefix='faros-report-chrome-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=subprocess.CREATE_NO_WINDOW)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
 cdp.call('Emulation.setEmulatedMedia',{'features':[{'name':'prefers-reduced-motion','value':'reduce'}]});cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 def login(actor,logout=False):
  if logout:cdp.js('document.querySelector(\'form[action$="/logout"]\').requestSubmit();true');wait('location.pathname==="/login"&&!!document.querySelector("#email")')
  else:cdp.call('Page.navigate',{'url':URL+'/login'});wait('!!document.querySelector("#email")')
  value('#email',fixture['actors'][actor]['email'],'input');value('#password',password,'input');cdp.js('document.querySelector("form").requestSubmit();true');wait('location.pathname==="/dashboard"&&!!document.querySelector("#premium-shell[data-ready=true]")')
 login('admin');stage='accepted previews'
 for module,name in [(None,'01-dashboard'),('statements','02-statements'),('bank','03-bank'),('ar','04-ar'),('ap','05-ap'),('working-capital','06-wc')]:
  cdp.call('Page.navigate',{'url':URL+('/dashboard' if module is None else '/workspace/'+module)});wait('!!document.querySelector("#premium-shell[data-ready=true]")');snapshot(name+'-preserved-1672x941')
 login('maker',True)
 params={'mode':'operational','environment':'Testing','currency':'IDR','period_start':'2026-11-01','cutoff':fixture['cutoff'],'ar_control':'AR_GL','ap_control':'AP_GL','sla_hours':48,'company_ids[]':fixture['company_ids']}
 def url(tab='Ringkasan',extra=None):return URL+'/dashboard?'+urllib.parse.urlencode(params|{'tab':tab}|(extra or {}),doseq=True)
 def goto(target):cdp.call('Page.navigate',{'url':target});wait('!!document.querySelector("#premium-shell[data-ready=true] [data-management-reports]")')
 stage='report tabs';goto(url());snapshot('07-summary-1672',True)
 check('white_panels_and_rounded_primary',cdp.js('getComputedStyle(document.querySelector(".management-two .control-card")).backgroundColor==="rgb(255, 255, 255)" && parseFloat(getComputedStyle(document.querySelector(".management-filters button")).borderRadius)>=8'))
 check('operational_source_not_fixture',cdp.js('!document.querySelector("#wc-preview-data") && document.body.innerText.includes("Data berasal dari bukti lokal FAROS")'))
 origin=cdp.js('performance.timeOrigin');click('.control-tabs a:nth-child(2)');wait('new URL(location.href).searchParams.get("tab")==="Bank" && !!document.querySelector("#premium-shell[data-ready=true]")');check('partial_navigation_keeps_document',cdp.js('performance.timeOrigin')==origin)
 for i,tab in enumerate(['Ringkasan','Bank','AR','AP','Exceptions','SLA','Closing Readiness','Riwayat']):goto(url(tab));snapshot('08-tab-'+str(i+1));check('tab_'+tab,cdp.js('document.querySelector(".control-tabs [aria-current=page]").textContent')==tab)
 stage='capture via native CSRF form';goto(url());cdp.js('document.querySelector(\'form[action$="/management/reports"]\').requestSubmit();true');wait('location.pathname.startsWith("/management/reports/")&&!!document.querySelector("#premium-shell[data-ready=true]")');report_id=cdp.js('location.pathname.split("/").pop()');snapshot('09-snapshot-1672',True)
 check('capture_success_feedback',cdp.js('document.body.innerText.includes("Snapshot laporan tersimpan")'))
 check('maker_export_not_offered',cdp.js('!document.querySelector(\'a[href$="/export"]\')'))
 status=cdp.js('fetch('+json.dumps(URL+'/management/reports/'+report_id+'/export')+').then(r=>r.status)');check('maker_export_server_denied',status==403)
 stage='manager private export';login('approver',True);goto(URL+'/management/reports/'+report_id);check('manager_export_offered',cdp.js('!!document.querySelector(\'a[href$="/export"]\')'))
 export=cdp.js('fetch('+json.dumps(URL+'/management/reports/'+report_id+'/export')+').then(async r=>({status:r.status,cache:r.headers.get("cache-control"),text:await r.text()}))');check('export_no_store_csv',export['status']==200 and 'no-store' in export['cache'] and 'company_id;' in export['text']);snapshot('10-manager-snapshot',True)
 stage='responsive and empty state'
 for width in [1440,1024,390]:cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':900,'deviceScaleFactor':1,'mobile':width<600});goto(url('Closing Readiness'));snapshot('11-responsive-'+str(width),True)
 goto(url(extra={'environment':'Production'}));snapshot('12-no-production-evidence',True);check('empty_data_not_ready',cdp.js('document.body.innerText.includes("NEEDS_EVIDENCE")&&document.body.innerText.includes("Belum tersedia")'))
 stage='native validation and pending';goto(url());check('filter_controls_have_labels',cdp.js('Array.from(document.querySelectorAll(".management-filters input:not([type=hidden]),.management-filters select")).every(e=>!!e.closest("label"))'))
 value('input[name=sla_hours]','0','input');cdp.js('document.querySelector(".management-filters").requestSubmit();true');check('native_invalid_does_not_submit',cdp.js('document.querySelector("input[name=sla_hours]").validity.rangeUnderflow && !document.querySelector(".management-filters").dataset.submitting'));value('input[name=sla_hours]','48','input')
 pending=cdp.js('(()=>{const f=document.querySelector(".management-filters"),b=f.querySelector("button[type=submit]");window.addEventListener("submit",e=>e.preventDefault(),{once:true});f.dispatchEvent(new Event("submit",{bubbles:true,cancelable:true}));return {disabled:b.disabled,busy:b.getAttribute("aria-busy"),text:b.textContent};})()');check('real_pending_disables_double_submit',pending['disabled'] and pending['busy']=='true' and 'Menghitung' in pending['text'])
 stage='CSRF and bounded benchmark'
 cookies=cdp.call('Network.getCookies',{'urls':[URL]})['cookies'];cookie='; '.join(v['name']+'='+v['value'] for v in cookies)
 try:csrf=urllib.request.urlopen(urllib.request.Request(URL+'/management/reports',data=b'request_key=x',headers={'Cookie':cookie,'Content-Type':'application/x-www-form-urlencoded'})).status
 except urllib.error.HTTPError as e:csrf=e.code
 check('csrf_missing_token_and_origin_refused',csrf==419)
 bench=php("config(['sap.local_currencies."+str(fixture['source_id'])+"'=>'IDR','sap.local_currencies."+str(fixture['peer_source_id'])+"'=>'IDR']);$u=App\\Models\\User::findOrFail("+str(fixture['actors']['approver']['id'])+");$p="+"json_decode("+repr(json.dumps({k:v for k,v in params.items() if k not in ['mode','company_ids[]']}|{'company_ids':fixture['company_ids']}))+",true);$n=0;Illuminate\\Support\\Facades\\DB::listen(function()use(&$n){$n++;});$t=hrtime(true);$a=app(App\\Services\\Reporting\\ManagementReports::class)->calculate($u,$p);echo json_encode(['companies'=>count($a['companies']),'banks'=>count($a['banks']),'documents'=>count($a['documents']),'ms'=>round((hrtime(true)-$t)/1e6,2),'queries'=>$n,'synthetic'=>true]);")
 (OUT/'report-benchmark.json').write_text(json.dumps(bench,indent=2),encoding='utf8');check('bounded_report_computed',bench['companies']==2 and bench['banks']==2)
 REQUESTS=[u.split('?',1)[0] for u in REQUESTS if u.startswith(('http:','https:')) and not u.startswith(URL+'/')]
 check('no_javascript_errors',not ERRORS);check('no_external_requests',not REQUESTS)
except Exception as e:
 failure={'stage':stage,'error':type(e).__name__};
 if cdp:
  try:snapshot('failure',True)
  except Exception:pass
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 if server:server.terminate();server.wait(timeout=10);log.close()
 if created:
  try:
   ids=[a['id'] for a in fixture['actors'].values()];companies=fixture['company_ids']
   cleaned=php("$ids="+json.dumps(ids)+";$companies="+json.dumps(companies)+";Illuminate\\Support\\Facades\\DB::transaction(function()use($ids,$companies){foreach($companies as $companyId){$c=App\\Models\\Company::findOrFail($companyId);if(!str_starts_with($c->company_code,'QAF_'))throw new RuntimeException('QA_SCOPE_REQUIRED');App\\Models\\BankAccount::where('company_id',$companyId)->update(['is_active'=>false]);App\\Models\\SapDataSource::where('company_id',$companyId)->update(['is_active'=>false]);$c->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.configuration_retired','company',$c->id,companyId:$c->id,after:['is_active'=>false]);}foreach($ids as $id){Illuminate\\Support\\Facades\\DB::table('user_roles')->where('user_id',$id)->delete();Illuminate\\Support\\Facades\\DB::table('user_company_access')->where('user_id',$id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$id)->delete();App\\Models\\User::findOrFail($id)->update(['is_active'=>false]);app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$id,$id,after:['is_active'=>false]);}});echo json_encode(true);")
  except Exception as e:cleanup_failure=type(e).__name__;failure=failure or {'stage':'cleanup','error':cleanup_failure}
 result={'scope':'Phase10/Reports','mode':MODE,'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'screenshots':SCREENS,'failure':failure,'processes_stopped':bool((not browser or browser.poll() is not None)and(not server or server.poll() is not None)),'qa_identity_retired':cleaned,'cleanup_failure':cleanup_failure}
 (OUT/'browser-results.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf8');print(json.dumps({k:result[k] for k in ['summary','failure','processes_stopped','qa_identity_retired']}))
 if failure or result['summary']['FAIL']:raise SystemExit(1)
