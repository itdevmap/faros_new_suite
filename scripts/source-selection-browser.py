"""Focused Bank-to-GL overview browser checks, synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/source-selection/2026-11-23/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,($e instanceof Illuminate\\Validation\\ValidationException?json_encode($e->errors()):get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
queue_name='qa_lat_'+secrets.token_hex(6);warm_worker=None;warm_log=None;REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Source selection normal-login regression in isolated Testing, no actual local finance changes','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as probe:
  probe.bind(('127.0.0.1',0));PORT=probe.getsockname()[1]
 fixture=php("config(['queue.default'=>'sync']);$qa=require '../scripts/qa-weekly-workspace.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 php('$u='+str(fixture['user']['id'])+";Illuminate\\Support\\Facades\\DB::table('user_roles')->insertOrIgnore(['user_id'=>$u,'role_id'=>App\\Models\\Role::where('code','finance_supervisor')->value('id')]);echo json_encode(['qa_role'=>true]);")
 env=os.environ.copy();env.update(FAROS_BANK_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE=queue_name,APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']),FAROS_HOLDING_COMPANY_IDS=json.dumps([fixture['holding_company_id']]))
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=512M','-d','max_execution_time=120','-S','127.0.0.1:'+str(PORT)+'','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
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
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));cdp.socket.settimeout(60)
 def event(method,p):
  if method=='Runtime.exceptionThrown':ERRORS.append(p.get('exceptionDetails',{}).get('exception',{}).get('description','runtime_exception'))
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
  raise RuntimeError('Browser readiness timeout: '+str(ERRORS[-1:]))
 def nav(path):
  before=cdp.js('performance.timeOrigin');cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+''+path});wait('performance.timeOrigin!=='+repr(before)+' && document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+'/context'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('faros:Testing')+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==='+json.dumps('faros:Testing')+' && !!document.querySelector("[data-global-source]")?.dataset.sourceRevision && document.querySelector("#premium-shell")?.dataset.ready==="true"')



 def picker():
  return cdp.js('(()=>{const f=document.querySelector("[data-global-source]");return {company:f.elements.context_company_id.value,source:f.elements.source_choice.value,id:f.dataset.sourceId,revision:f.dataset.sourceRevision}})()')
 def choose(source,company):
  before=picker()['revision']
  cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.context_company_id.value='+json.dumps(str(company) if company else '')+';f.elements.context_company_id.dispatchEvent(new Event("change"));f.elements.source_choice.value='+json.dumps(source)+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
  wait('document.querySelector("[data-global-source]")?.dataset.sourceRevision!=='+json.dumps(before)+' && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 def snap(name):
  (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
  result['screenshots'].append(name+'.png')
 nav('/workspace/working-capital?tab=Budget%20Mingguan')
 choose('sap:'+str(fixture['source_ids'][0]),fixture['company_ids'][0])
 check('apply_sap_keeps_company_and_source',picker()['company']==str(fixture['company_ids'][0]) and picker()['id']==str(fixture['source_ids'][0]))
 snap('sap-source-applied')
 for tab in ['Ringkasan','Saldo Cut-off','Rencana AR','Rencana AP','Forecast','Funding Holding','Budget vs Actual','Laporan','Budget Mingguan']:
  # Click actual SPA links, so query preservation is exercised too.
  old=cdp.js('location.href');origin=cdp.js('performance.timeOrigin')
  cdp.js('(()=>{const a=[...document.querySelectorAll("nav[aria-label=\\"Working Capital\\"] a")].find(a=>a.textContent.trim()==='+json.dumps(tab)+');if(!a)throw Error("missing tab");a.click();return true})()')
  wait('document.querySelector("#premium-shell")?.dataset.ready==="true" && new URLSearchParams(location.search).get("tab")==='+json.dumps(tab))
  check(tab+'_keeps_sap_scope',picker()['id']==str(fixture['source_ids'][0]) and picker()['company']==str(fixture['company_ids'][0]))
  check(tab+'_navigation_uses_spa',cdp.js('performance.timeOrigin')==origin)
 nav('/workspace/working-capital?tab=Forecast')
 check('refresh_keeps_sap_scope',picker()['id']==str(fixture['source_ids'][0]))
 choose('faros:Testing',fixture['company_ids'][0])
 check('company_only_scope_persists',picker()['id']=='' and picker()['company']==str(fixture['company_ids'][0]))
 choose('faros:Testing',None)
 check('all_sources_explicitly_selectable',picker()['id']=='' and picker()['company']=='')
 nav('/workspace/working-capital?tab=Ringkasan')
 check('all_company_consolidation_available',cdp.js('document.querySelectorAll("[data-cc-company]").length')==3)
 snap('all-source-consolidation')
 choose('sap:'+str(fixture['source_ids'][0]),fixture['company_ids'][0])
 nav('/workspace/statements?tab=Upload%20Manual')
 check('related_statements_keeps_source',picker()['id']==str(fixture['source_ids'][0]))
 check('no_javascript_error',not ERRORS)
 check('no_financial_http_mutation',not any(r['method']=='POST' and r['path'] not in ['/login','/context/source'] for r in result['requests']))
except Exception as e:
 failure=type(e).__name__+': '+str(e)
 if cdp:
  try:
   (OUT/'failure-screen.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
   result['layout_failure']=cdp.js('JSON.stringify([...document.querySelectorAll("#main-content > *,[data-weekly-workspace] > *,.wcw-funding-grid > *")].map(e=>({tag:e.tagName,cls:e.className,width:e.getBoundingClientRect().width,right:e.getBoundingClientRect().right,scroll:e.scrollWidth})).filter(e=>e.right>innerWidth))')
  except Exception:pass
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 if server:server.terminate();server.wait(timeout=15)
 if log:log.close()
 if fixture:
  try:result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(fixture)) + ",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
  except Exception:result['qa_retired']=False
 result['javascript_errors']=ERRORS;result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None)
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failed':sum(not c['passed'] for c in result['checks']),'failure':failure,'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}))
 if failure or not result.get('qa_retired'):raise SystemExit(1)
