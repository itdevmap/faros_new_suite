"""Focused latency + async display browser checks derived from the existing native allocation harness. Synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/bank-matching-latency/2026-11-22/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
queue_name='qa_lat_'+secrets.token_hex(6);warm_worker=None;warm_log=None;REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Synthetic Testing, normal login, one manual draft POST only; no financial approval or SAP calls','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as probe:
  probe.bind(('127.0.0.1',0));PORT=probe.getsockname()[1]
 fixture=php("$qa=require '../scripts/qa-bank-multiple-allocation.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 env=os.environ.copy();env.update(FAROS_BANK_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE=queue_name,APP_ENV='testing',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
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
 path='/workspace/bank?'+urllib.parse.urlencode({'tab':'Matching','account_id':fixture['account_ids'][0],'snapshot_id':fixture['snapshot_id'],'cutoff':'2026-11-02','bank_transaction_id':fixture['transaction_ids'][0]})
 def ready():wait('!!document.querySelector("[data-bank-document-allocation]") && !document.querySelector("[data-bank-document-allocation][aria-busy]") && document.querySelectorAll("[data-ma-rows] [data-ma-check]").length>=2')
 def select_two():
  for index in [0,1]:cdp.js(f'(()=>{{const rows=[...document.querySelectorAll("[data-ma-rows] tr")].filter(r=>r.children[2].textContent==="AR");rows[{index}].querySelector("input[type=checkbox]").click();return true}})()')
 def snapshot(name):
  cdp.js('(()=>{const a=document.querySelector("[data-multiple-allocation]");window.scrollTo({top:a.getBoundingClientRect().top+scrollY,left:0,behavior:"instant"});return true})()');time.sleep(.2)
  box=cdp.js('(()=>{const b=document.querySelector("[data-multiple-allocation]").getBoundingClientRect();return {x:b.x+scrollX,y:b.y+scrollY,width:b.width,height:b.height,scale:1}})()')
  (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':True,'clip':box})['data']));result['screenshots'].append(name+'.png');result.setdefault('capture_boxes',{})[name]=box
  (OUT/(name+'-viewport.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']));result['screenshots'].append(name+'-viewport.png')
 start=time.monotonic();nav(path);result['cold_page_seconds']=round(time.monotonic()-start,3)
 check('cold_matching_page_visible_before_worker',cdp.js('!!document.querySelector("[data-bank-workbench]") && !!document.querySelector("[data-bank-summary-pending]")'))
 wait('!!document.querySelector("[data-bank-document-allocation][aria-busy]")')
 check('stopped_worker_keeps_save_disabled_and_loading_visible',cdp.js('document.querySelector("[data-ma-save]").disabled && !document.querySelector("[data-ma-loading]").hidden'))
 queued=php("echo json_encode(Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue',"+json.dumps(queue_name)+")->count());")
 check('duplicate_pending_gets_enqueue_one_unique_display_job',queued==1)
 result['pending_unique_jobs']=queued
 (OUT/'pending-desktop.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
 warm_log=(OUT/'warm-worker.log').open('w',encoding='utf8')
 warm_worker=subprocess.Popen([PHP,'-d','memory_limit=512M','artisan','queue:work','database','--queue='+queue_name,'--sleep=1','--tries=1','--timeout=120'],cwd=APP,env=env,stdout=warm_log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 ready();wait('!document.querySelector("[data-bank-summary-pending]")')
 check('background_display_completes_and_updates_summary_without_reload',cdp.js('!!document.querySelector("[data-bank-workbench]") && !document.querySelector("[data-bank-summary-pending]")'))
 check('initial_native_checklist_no_manual_journal_key' ,cdp.js('!!document.querySelector("[data-ma-check]") && !document.querySelector("[data-multiple-allocation] input[name*=gl_key]")'))
 select_two();check('two_invoices_total_200000_remaining_zero',cdp.js('document.querySelector("[data-ma-total]").textContent==="Rp 200.000" && document.querySelector("[data-ma-remaining]").textContent==="Rp 0" && !document.querySelector("[data-ma-save]").disabled'))
 check('same_payment_parent_disabled',cdp.js('[...document.querySelectorAll("[data-ma-rows] tr")].find(r=>r.children[2].textContent==="IP").querySelector("input").disabled'))
 check('bigint_exact_beyond_number_precision',cdp.js('(async()=>{const m=await import("/js/bank-multiple-allocation.js");return m.formatMoney(m.rawMoney("9999999999999999.1234"))==="9.999.999.999.999.999,1234" && m.inputMoney("1.200.000,25").toString()==="12000002500" && m.inputMoney("1.2")===null})()'))
 cdp.js('(()=>{const a=document.querySelector("[data-ma-amount]");a.value="120.000,0001";a.dispatchEvent(new Event("input",{bubbles:true}));return true})()');check('overcapacity_disabled',cdp.js('document.querySelector("[data-ma-save]").disabled && document.querySelector("[data-ma-total]").textContent==="Rp 200.000,0001"'))
 cdp.js('(()=>{const a=document.querySelector("[data-ma-amount]");a.value="100.000";a.dispatchEvent(new Event("input",{bubbles:true}));return true})()');check('partial_allocation_remaining_exact',cdp.js('document.querySelector("[data-ma-remaining]").textContent==="Rp 20.000"'))
 cdp.js('(()=>{const a=document.querySelector("[data-ma-amount]");a.value="120.000";a.dispatchEvent(new Event("input",{bubbles:true}));return true})()')
 for width in [1672,1440,1024,390]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False});time.sleep(.2);before_capture=cdp.js('({scroll:document.documentElement.scrollWidth,width:innerWidth})');snapshot('checklist-'+str(width));metrics=cdp.js('(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,offenders:[...document.querySelectorAll("body *")].filter(e=>{const b=e.getBoundingClientRect();return b.width>0 && b.right>innerWidth+1 && !e.closest(".ma-scroll")}).filter(e=>["DIV","SECTION","FORM","NAV","DIALOG","MAIN","ASIDE","HEADER"].includes(e.tagName)).slice(0,30).map(e=>({tag:e.tagName,cls:String(e.className),right:e.getBoundingClientRect().right,width:e.getBoundingClientRect().width,overflow:getComputedStyle(e).overflowX,client:e.clientWidth,scroll:e.scrollWidth}))}))()');metrics['before_capture']=before_capture;metrics['isolate']=cdp.js('(()=>{const a=document.querySelector("[data-multiple-allocation]");return [...a.children,...document.querySelector("[data-bank-document-allocation]").children].map(e=>{const old=e.style.display;e.style.display="none";const w=document.documentElement.scrollWidth;e.style.display=old;return {tag:e.tagName,cls:e.className,attrs:[...e.attributes].map(a=>a.name).filter(a=>a.startsWith("data-")),width:w}})})()');metrics['hide_allocation']=cdp.js('(()=>{const a=document.querySelector("[data-multiple-allocation]");a.hidden=true;const w=document.documentElement.scrollWidth;a.hidden=false;return w})()');metrics['hide_closed_menu']=cdp.js('(()=>{const a=[...document.querySelectorAll(".canonical-toolbar details:not([open]) .canonical-menu-panel")];a.forEach(e=>e.style.display="none");const w=document.documentElement.scrollWidth;a.forEach(e=>e.style.removeProperty("display"));return w})()');metrics['containers']=cdp.js('[...document.querySelectorAll(".ma-scroll,.ma-table,[data-bank-document-allocation],.canonical-toolbar,.canonical-menu-panel")].map(e=>({cls:e.className,width:e.getBoundingClientRect().width,right:e.getBoundingClientRect().right,scroll:e.scrollWidth,client:e.clientWidth,overflow:getComputedStyle(e).overflowX,display:getComputedStyle(e).display}))');result.setdefault('layout',[]).append(metrics);check('contained_layout_'+str(width),metrics['scroll']<=metrics['width'])
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1440,'height':1000,'deviceScaleFactor':1,'mobile':False})
 loading=cdp.js('document.querySelector("[data-ma-add]").click();!document.querySelector("[data-ma-loading]").hidden && document.querySelector("[data-ma-save]").disabled');check('loading_state_real_request',loading)
 wait('!document.querySelector("[data-bank-document-allocation][aria-busy]")');check('accessible_native_dialog',cdp.js('document.querySelector("[data-ma-picker]").open'))
 cdp.js('document.querySelector("[data-ma-query]").value="NOT_FOUND_QA";document.querySelector("[data-ma-search]").click();true');wait('!document.querySelector("[data-bank-document-allocation][aria-busy]")');check('empty_search_state',cdp.js('document.querySelector("[data-ma-picker-rows]").textContent.includes("Tidak ada dokumen")'))
 cdp.js('document.querySelector("[data-ma-query]").value="12011";document.querySelector("[data-ma-type]").value="AR";document.querySelector("[data-ma-search]").click();true');wait('!document.querySelector("[data-bank-document-allocation][aria-busy]")');check('server_search_type_and_selection_retained',cdp.js('document.querySelector("[data-ma-picker-rows]").textContent.includes("AR-12011") && document.querySelector("[data-ma-picker-rows] input").checked'))
 cdp.js('document.querySelector("[data-ma-picker] [data-ma-close]").click();true')
 cdp.call('Network.setBlockedURLs',{'urls':['*bank/allocation-documents*']});cdp.js('document.querySelector("[data-ma-add]").click();true');wait('!document.querySelector("[data-ma-retry]").hidden');check('fetch_error_disables_financial_submit',cdp.js('!document.querySelector("[data-ma-error]").hidden && document.querySelector("[data-ma-save]").disabled'))
 cdp.js('document.querySelector("[data-ma-picker] [data-ma-close]").click();true');cdp.call('Network.setBlockedURLs',{'urls':[]});cdp.js('document.querySelector("[data-ma-retry]").click();true');wait('!document.querySelector("[data-bank-document-allocation][aria-busy]")');check('retry_preserves_choices',cdp.js('document.querySelector("[data-ma-total]").textContent==="Rp 200.000" && !document.querySelector("[data-ma-save]").disabled'))
 cdp.js('document.querySelector("[data-ma-document]").click();true');check('source_document_detail_without_sap_navigation',cdp.js('document.querySelector("[data-ma-detail]").open && document.querySelector("[data-ma-facts]").textContent.includes("AR-12010")'));cdp.js('document.querySelector("[data-ma-detail-close]").click();true')
 # Native submit must survive shared pending/double-submit handling.
 cdp.js('(()=>{const b=document.querySelector("[data-ma-save]");b.click();b.click();return true})()');wait('!!new URL(location.href).searchParams.get("case_id") && !!document.querySelector("[data-selected-allocation-documents]")')
 check('native_draft_persists_two_documents',cdp.js('document.querySelectorAll("[data-selected-allocation-documents] tbody tr").length===2'))
 proof=php('$sid='+str(fixture['source_ids'][0])+";echo json_encode(['cases'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',$sid)->count(),'status'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',$sid)->value('status'),'allocations'=>App\\Models\\BankAllocation::where('sap_data_source_id',$sid)->count(),'audit'=>app(App\\Services\\AuditTrailService::class)->verify()]);")
 result['proof']=proof;check('one_draft_no_approval_no_double_cash',proof['cases']==1 and proof['status']=='draft' and proof['allocations']==0 and proof['audit'])
 check('native_double_submit_one_request',len([r for r in result['requests'] if r['method']=='POST' and r['path']=='/bank/cases'])==1)
 check('no_unhandled_javascript_error',not ERRORS)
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
  try:result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
  except Exception:result['qa_retired']=False
 result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None) and (warm_worker is None or warm_worker.poll() is not None)
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failed':sum(not c['passed'] for c in result['checks']),'failure':failure,'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}))
 if failure or not result.get('qa_retired'):raise SystemExit(1)
