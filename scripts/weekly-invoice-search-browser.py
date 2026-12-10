"""Focused partial AR/AP invoice search browser checks; isolated synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/wc-invoice-search/2026-12-10/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,($e instanceof Illuminate\\Validation\\ValidationException?json_encode($e->errors()):get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
queue_name='qa_lat_'+secrets.token_hex(6);warm_worker=None;warm_log=None;REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Owned synthetic Testing only; normal browser login; synthetic baselines and explicit QA draft edits; no SAP requests or operational finance changes','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 print(('PASS ' if value else 'FAIL ')+name,flush=True)
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as probe:
  probe.bind(('127.0.0.1',0));PORT=probe.getsockname()[1]
 fixture=php("config(['queue.default'=>'sync']);$qa=require '../scripts/qa-weekly-workspace.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 php('$u='+str(fixture['user']['id'])+";Illuminate\\Support\\Facades\\DB::table('user_roles')->insertOrIgnore(['user_id'=>$u,'role_id'=>App\\Models\\Role::where('code','finance_supervisor')->value('id')]);echo json_encode(['qa_role'=>true]);")
 env=os.environ.copy();env.update(FAROS_BANK_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE=queue_name,APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']),FAROS_HOLDING_COMPANY_IDS=json.dumps([fixture['holding_company_id']]))
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:'+str(PORT)+'','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen('http://127.0.0.1:'+str(PORT)+'/login',timeout=2).close();break
  except Exception:time.sleep(.1)
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self,'on_event'):\n                self.on_event(message['method'],message.get('params',{}))")
 exec(compile(src,'<owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-invoice-search-qa-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 def event(method,p):
  if method=='Runtime.exceptionThrown':ERRORS.append(p.get('exceptionDetails',{}).get('exception',{}).get('description','runtime_exception'))
  if method=='Network.requestWillBeSent':result['requests'].append({'method':p['request']['method'],'path':urllib.parse.urlparse(p['request']['url']).path})
 cdp.socket.settimeout(45)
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
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+'/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('faros:Testing')+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==='+json.dumps('faros:Testing')+' && !document.querySelector(".premium-shell-loading")')



 base={'mode':'operational','company':str(fixture['company_ids'][0]),'environment':'Testing','currency':'IDR','bank_account_id':fixture['account_ids'][0],'cutoff':fixture['cutoff'],'week_start':fixture['week']}
 def open_tab(tab):
  nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab=tab)))
  wait('document.querySelector("[data-weekly-workspace]")?.dataset.mounted==="1" && !!document.querySelector("[data-weekly-invoice-results]")')
 def search(value,count):
  cdp.js('(()=>{const e=document.querySelector("[data-weekly-invoice-filter] input[name=search]");e.focus();e.value='+json.dumps(value)+';e.dispatchEvent(new Event("input",{bubbles:true}));return true})()')
  wait('document.querySelector("[data-weekly-search-status]")?.textContent==='+json.dumps(str(count)+' invoice sesuai filter.')+' && document.querySelector("[data-weekly-invoice-results]")?.getAttribute("aria-busy")!=="true" && new URL(location.href).searchParams.get("search")==='+json.dumps(value))
 def screenshot(name):
  cdp.js('document.querySelector("[data-weekly-invoice-filter]").scrollIntoView({block:"start"});true');time.sleep(.2)
  (OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
  result['screenshots'].append(name)
 open_tab('Rencana AP')
 requests_start=len(result['requests'])
 cdp.js('window.searchOrigin=performance.timeOrigin;window.searchInput=document.querySelector("[data-weekly-invoice-filter] input[name=search]");window.searchInput.focus();true')
 cdp.call('Input.insertText',{'text':'vend'})
 wait('document.querySelector("[data-weekly-search-status]")?.textContent==="36 invoice sesuai filter."')
 check('partial_vendor_without_enter',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length===15'))
 check('focus_and_document_preserved',cdp.js('window.searchOrigin===performance.timeOrigin && document.activeElement===window.searchInput && window.searchInput.selectionStart===4'))
 check('nothing_selected_automatically',cdp.js('[...document.querySelectorAll("[data-weekly-invoice] [data-field=checked]")].every(e=>!e.checked)'))
 cdp.js('''document.querySelector('.wcw-invoice-pager a[href*="invoice_page=2"]').click();true''')
 wait('new URL(location.href).searchParams.get("invoice_page")==="2" && document.querySelector("[data-weekly-invoice-results]")?.getAttribute("aria-busy")!=="true"')
 check('pagination_retains_partial_filter',cdp.js('window.searchOrigin===performance.timeOrigin && document.querySelectorAll("[data-weekly-invoice]").length===15 && document.querySelector("input[name=search]").value==="vend"'))
 search('HETIC-AP-3',8)
 check('partial_number_resets_page_and_searches_entire_source',cdp.js('!new URL(location.href).searchParams.has("invoice_page") && [...document.querySelectorAll("[data-weekly-invoice]")].some(e=>e.dataset.document==="SYNTHETIC-AP-36")'))
 screenshot('ap-partial-document-desktop.png')
 search('no-such-document',0)
 check('no_results_explicit',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length===0 && document.querySelector(".wcw-invoices").textContent.includes("Tidak ada invoice open")'))
 search('',36)
 check('clearing_restores_full_list',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length===15'))
 check('search_does_not_post_financial_state',not any(r['method']=='POST' for r in result['requests'][requests_start:]))
 # Delay delivery of an actual GET result and type a replacement before releasing it.
 cdp.js('''window.realSearchFetch=window.fetch;window.fetch=(...args)=>{const isList=String(args[0]).includes('/workspace/working-capital?');if(isList&&window.delayOneSearch){window.delayOneSearch=false;return window.realSearchFetch(...args).then(r=>new Promise(resolve=>{window.releaseSearch=()=>resolve(r)}));}return window.realSearchFetch(...args)};window.delayOneSearch=true;const e=window.searchInput;e.value='AP-1';e.dispatchEvent(new Event('input',{bubbles:true}));true''')
 wait('typeof window.releaseSearch==="function"')
 cdp.js('window.searchInput.value="AP-36";window.searchInput.dispatchEvent(new Event("input",{bubbles:true}));true');time.sleep(.45)
 cdp.js('window.releaseSearch();true')
 wait('new URL(location.href).searchParams.get("search")==="AP-36" && document.querySelector("[data-weekly-search-status]").textContent==="1 invoice sesuai filter."')
 check('latest_query_wins_over_delayed_response',cdp.js('document.querySelector("[data-weekly-invoice]").dataset.document==="SYNTHETIC-AP-36"'))
 cdp.js('window.fetch=(...args)=>String(args[0]).includes("/workspace/working-capital?")?Promise.resolve(new Response("",{status:503})):window.realSearchFetch(...args);window.searchInput.value="vend";window.searchInput.dispatchEvent(new Event("input",{bubbles:true}));true')
 wait('document.querySelector("[data-weekly-search-status]")?.classList.contains("control-error")')
 check('failed_request_keeps_prior_rows_and_shows_error',cdp.js('document.querySelector("[data-weekly-invoice]").dataset.document==="SYNTHETIC-AP-36"'))
 cdp.js('window.fetch=window.realSearchFetch;document.querySelector("[data-weekly-invoice-filter]").requestSubmit();true')
 wait('document.querySelector("[data-weekly-search-status]").textContent==="36 invoice sesuai filter."')
 check('apply_retries_failed_request',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length===15'))
 # Explicit edits affect owned synthetic QA drafts only.
 cdp.js('(()=>{const row=document.querySelector("[data-weekly-invoice]");window.chosenDocument=row.dataset.document;row.querySelector("[data-field=amount]").value="12500.2500";row.querySelector("[data-field=pic]").value="Synthetic finance";row.querySelector("[data-field=checked]").click();return true})()')
 wait('document.querySelector("[data-weekly-save-state]")?.textContent.includes("Draft tersimpan")')
 search('AP-36',1);search('vend',36)
 check('selection_amount_and_pic_survive_filtering',cdp.js('(()=>{const r=[...document.querySelectorAll("[data-weekly-invoice]")].find(r=>r.dataset.document===window.chosenDocument);return !!r && r.querySelector("[data-field=checked]").checked && r.querySelector("[data-field=amount]").value==="12500.2500" && r.querySelector("[data-field=pic]").value==="Synthetic finance"})()'))
 cdp.js('document.querySelector("[data-weekly-invoice-results] > .wcw-toolbar a[href*=selected_only]").click();true')
 wait('new URL(location.href).searchParams.get("selected_only")==="1" && document.querySelector("[data-weekly-invoice-results]").getAttribute("aria-busy")!=="true"')
 search('no-such-document',0);search('vend',1)
 check('selected_only_supports_partial_search',cdp.js('document.querySelector("[data-weekly-invoice] [data-field=checked]").checked'))
 cdp.js('(()=>{const e=document.querySelector("[data-weekly-invoice] [data-field=amount]");e.value="999999999";e.dispatchEvent(new Event("change",{bubbles:true}));window.searchInput.value="AP-36";window.searchInput.dispatchEvent(new Event("input",{bubbles:true}));return true})()')
 wait('document.querySelector("[data-weekly-search-status]").textContent.includes("Perbaiki baris")')
 check('invalid_invoice_cannot_be_hidden_to_bypass_validation',cdp.js('!!document.querySelector("[data-weekly-invoice][data-invalid]") && document.querySelector("[data-weekly-save]").disabled'))
 cdp.js('(()=>{const e=document.querySelector("[data-weekly-invoice][data-invalid] [data-field=amount]");e.value="12500.2500";e.dispatchEvent(new Event("change",{bubbles:true}));return true})()')
 wait('!document.querySelector("[data-weekly-invoice][data-invalid]") && document.querySelector("[data-weekly-save-state]").textContent.includes("Draft tersimpan")')
 open_tab('Rencana AR');search('cust',36)
 check('partial_customer_supported_in_ar',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length===15'))
 search('AR-36',1)
 check('partial_ar_number_supported',cdp.js('document.querySelector("[data-weekly-invoice]").dataset.document==="SYNTHETIC-AR-36"'))
 screenshot('ar-partial-document-desktop.png')
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True})
 search('cust',36)
 check('mobile_search_does_not_overflow_page',cdp.js('document.documentElement.scrollWidth<=innerWidth && document.querySelector("[data-weekly-invoice-filter] input[name=search]").getBoundingClientRect().width>100'))
 screenshot('ar-partial-mobile.png')
 check('no_javascript_exceptions',not ERRORS)
 check('no_browser_sap_requests',not any('/b1s/' in r['path'] for r in result['requests']))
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
