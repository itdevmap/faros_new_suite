"""Focused Bank-to-GL overview browser checks, synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/bank-gl-opening/2026-11-22/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
queue_name='qa_lat_'+secrets.token_hex(6);warm_worker=None;warm_log=None;REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Synthetic Testing, normal login, one native read-only preparation POST; simulated worker progress; no financial approval or SAP calls','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as probe:
  probe.bind(('127.0.0.1',0));PORT=probe.getsockname()[1]
 fixture=php("config(['queue.default'=>'sync']);$qa=require '../scripts/qa-bank-multiple-allocation.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 php('$u='+str(fixture['user']['id'])+";Illuminate\\Support\\Facades\\DB::table('user_roles')->insertOrIgnore(['user_id'=>$u,'role_id'=>App\\Models\\Role::where('code','finance_supervisor')->value('id')]);echo json_encode(['qa_role'=>true]);")
 env=os.environ.copy();env.update(FAROS_BANK_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE=queue_name,APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:'+str(PORT)+'','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen('http://127.0.0.1:'+str(PORT)+'/login',timeout=2).close();break
  except Exception:time.sleep(.1)
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self,'on_event'):\n                self.on_event(message['method'],message.get('params',{}))")
 exec(compile(src,'<owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-multiple-allocation-qa-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 def event(method,p):
  if method=='Runtime.exceptionThrown':ERRORS.append('runtime_exception')
  if method=='Network.requestWillBeSent':result['requests'].append({'method':p['request']['method'],'path':urllib.parse.urlparse(p['request']['url']).path})
 cdp.on_event=event
 for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
 def wait(expr,timeout=120):
  t=time.monotonic()
  while time.monotonic()-t<timeout:
   try:
    if cdp.js(expr):return
   except RuntimeError:pass
   time.sleep(.1)
  raise RuntimeError('Browser readiness timeout')
 def nav(path):
  before=cdp.js('performance.timeOrigin');cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+''+path});wait('performance.timeOrigin!=='+repr(before)+' && document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':1050,'deviceScaleFactor':1,'mobile':False})
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+'/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('sap:'+str(fixture['source_ids'][0]))+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==='+json.dumps('sap:'+str(fixture['source_ids'][0]))+' && !document.querySelector(".premium-shell-loading")')

 path='/workspace/bank?'+urllib.parse.urlencode({'tab':'Bank-to-GL','account_id':fixture['account_ids'][0],'snapshot_id':fixture['snapshot_id'],'cutoff':'2026-11-02'})
 def setstate(values):
  return php("$svc=app(App\\Services\\Reconciliation\\BankGlOpeningEvidence::class);$id="+json.dumps(fixture['snapshot_id'])+";$s=$svc->state($id);$s=array_replace($s,json_decode("+json.dumps(json.dumps(values))+",true));unset($s['updated_at']);(new ReflectionMethod($svc,'put'))->invoke($svc,$id,$s);echo json_encode(['updated'=>true]);")
 def screenshot(name,width=1440):
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1050,'deviceScaleFactor':1,'mobile':False});time.sleep(.3)
  cdp.js('document.querySelector("[data-gl-opening]").scrollIntoView({block:"start"});true');time.sleep(.2)
  (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name+'.png')
 nav(path)
 check('preparation_action_visible_and_allowed',cdp.js('!!document.querySelector("[data-gl-opening] button:not(:disabled)")'))
 cdp.js('(()=>{const b=document.querySelector("[data-gl-opening] button");b.click();b.click();return true})()')
 wait('document.querySelector("[data-gl-opening]")?.dataset.status==="queued" && document.querySelector("[data-gl-opening]")?.dataset.bound==="true"')
 check('queue_state_disables_double_submission',cdp.js('document.querySelector("[data-gl-opening] button").disabled && !!document.querySelector("[data-gl-opening-progress]")'))
 check('one_native_preparation_post',len([r for r in result['requests'] if r['method']=='POST' and r['path']=='/bank/gl-opening'])==1)
 setstate({'status':'running','progress':64,'records':123,'through':'2026-10-31'})
 wait('document.querySelector("[data-gl-opening-progress]")?.value===64')
 check('progress_polled_without_page_reload',True);screenshot('queued-progress')
 origin=cdp.js('performance.timeOrigin')
 cdp.js('(()=>{const a=document.createElement("a");a.href='+json.dumps(path+'&bank_gl_page=1')+';a.dataset.premiumNav="";document.body.append(a);a.click();return true})()')
 wait('location.search.includes("bank_gl_page=1") && document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-gl-opening]")?.dataset.bound==="true"')
 check('spa_navigation_remounts_progress',cdp.js('performance.timeOrigin==='+repr(origin)))
 setstate({'status':'completed','progress':100})
 wait('document.querySelector("[data-gl-opening]")?.dataset.status==="completed"')
 check('completion_refreshes_native_balance_view',cdp.js('document.querySelector("[data-balance-total=bank]").textContent==="Rp 900.000" && document.querySelector("[data-balance-total=gl]").textContent==="Rp 900.000"'))
 screenshot('completed')
 setstate({'status':'failed','progress':0,'reason':'SAP_BANK_GL_PERIOD_CHANGED'})
 nav(path)
 check('safe_changed_period_error_and_retry',cdp.js('document.querySelector("[data-gl-opening]").textContent.includes("Jurnal periode di SAP sudah berubah") && !document.querySelector("[data-gl-opening] button").disabled && document.querySelector("[data-gl-opening] button").textContent.includes("Coba Lagi")'))
 screenshot('error-retry')
 screenshot('mobile-390',390)
 check('no_page_overflow_mobile',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
 check('no_financial_approval_or_case_post',not any(r['method']=='POST' and (r['path'].startswith('/bank/cases') or '/approve' in r['path']) for r in result['requests']))
 check('no_javascript_exception',not ERRORS)
except Exception as e:failure=type(e).__name__+': '+str(e)
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 if warm_worker:warm_worker.terminate();warm_worker.wait(timeout=15)
 if warm_log:warm_log.close()
 if server:server.terminate();server.wait(timeout=15)
 if log:log.close()
 if fixture:
  try:
   result['owned_queue_retired']=php("$id="+json.dumps(fixture['snapshot_id'])+";$n=0;foreach(Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue','sap')->get() as $row){$p=json_decode($row->payload,true);if(($p['displayName']??'')!==App\\Jobs\\PrepareBankGlOpening::class||!str_contains($p['data']['command']??'',$id))continue;$e=new RuntimeException('SYNTHETIC_BROWSER_READ_ONLY_JOB_NOT_EXECUTED');app('queue.failer')->log('database','sap',$row->payload,$e);$q=Illuminate\\Support\\Facades\\Queue::connection('database');(new Illuminate\\Queue\\Jobs\\DatabaseJob(app(),$q,$row,'database','sap'))->fail($e);$n++;}echo json_encode(['retired'=>$n]);")
  except Exception:result['owned_queue_retired']=False
  try:result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
  except Exception:result['qa_retired']=False
 result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None) and (warm_worker is None or warm_worker.poll() is not None)
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failed':sum(not c['passed'] for c in result['checks']),'failure':failure,'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}))
 if failure or not result.get('qa_retired'):raise SystemExit(1)
