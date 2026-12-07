"""Owned native browser checks for Bank KPI cards; synthetic Testing only, read-only after fixture seed."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/bank-summary/2026-11-19/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Synthetic Testing; normal login; no financial mutation after fixture seed, no external SAP calls, no global policy changes','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as p:
  if p.connect_ex(('127.0.0.1',8890))==0:raise RuntimeError('Owned QA port busy; existing server preserved')
 fixture=php("$qa=require '../scripts/qa-bank-summary.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 env=os.environ.copy();env.update(APP_ENV='testing',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_V2_MATCHING='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:8890','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen('http://127.0.0.1:8890/login',timeout=2).close();break
  except Exception:time.sleep(.1)
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self, 'on_event'):\n                self.on_event(message['method'], message.get('params', {}))");exec(compile(src,'<owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-summary-owned-chrome-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));errors=[]
 def event(method,p):
  if method=='Runtime.exceptionThrown':errors.append('runtime_exception')
  if method=='Network.requestWillBeSent':result['requests'].append({'method':p['request']['method'],'path':urllib.parse.urlparse(p['request']['url']).path})
 cdp.on_event=event
 for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
 def wait(expr,timeout=90):
  start=time.monotonic()
  while time.monotonic()-start<timeout:
   try:
    if cdp.js(expr):return
   except RuntimeError:pass
   time.sleep(.1)
  raise RuntimeError('Owned Bank summary browser readiness timeout')
 def nav(path):
  cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890'+path});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname==="/dashboard" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'faros:Testing'})}).then(r=>r.ok)")
 query={'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][0],'snapshot_id':fixture['snapshot_id'],'cutoff':'2026-11-03'};path='/workspace/bank?'+urllib.parse.urlencode(query)
 nav(path)
 counts=lambda:cdp.js('Object.fromEntries(Array.from(document.querySelectorAll("[data-summary-card][data-count]")).map(e=>[e.dataset.summaryCard,Number(e.dataset.count)]))')
 check('real_signed_fixture_counts_all_three_exclusive_categories',counts()=={'matched':1,'review':1,'unmatched':1})
 check('correct_percentage_denominator',cdp.js('document.querySelector("[data-bank-summary]").dataset.summaryTotal==="3" && document.querySelector("[data-bank-summary]").innerText.match(/33,3%/g).length===3'))
 check('pending_approval_is_explicit',cdp.js('document.querySelector("[data-bank-summary]").innerText.includes("1 masih menunggu approval")'))
 check('difference_uses_original_exact_movement_and_period',cdp.js('document.querySelector("[data-summary-card=difference]").dataset.difference==="75000.0000" && document.querySelector("[data-summary-card=difference]").innerText.includes("Rp 75.000") && document.querySelector("[data-summary-card=difference]").innerText.includes("03 Nov 2026")'))
 check('missing_previous_baseline_does_not_invent_a_trend',cdp.js('document.querySelector("[data-summary-card=difference]").innerText.includes("Tren sebelumnya belum tersedia")'))
 for width in [1440,1100,768,390]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':width<600});cdp.js('scrollTo(0,0);true');time.sleep(.4)
  state=cdp.js('(()=>{const cards=Array.from(document.querySelectorAll(".bank-summary-card"));return {overflow:document.documentElement.scrollWidth>innerWidth,contained:cards.every(e=>{const a=e.getBoundingClientRect(),b=e.querySelector(".bank-summary-copy").getBoundingClientRect(),i=e.querySelector(".bank-summary-icon").getBoundingClientRect();return b.left>=i.right && b.right<=a.right+1 && Array.from(e.querySelectorAll("h2,strong,p,small")).every(x=>x.getBoundingClientRect().right<=a.right+1)}),columns:getComputedStyle(document.querySelector(".bank-summary")).gridTemplateColumns.split(" ").length}})()')
  check('no_overflow_or_overlap_'+str(width),not state['overflow'] and state['contained']);check('responsive_column_count_'+str(width),state['columns']==(4 if width==1440 else 2 if width in [1100,768] else 1))
  name=f'bank-summary-{width}.png';(OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append({'file':name,**state})
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1440,'height':1000,'deviceScaleFactor':1,'mobile':False})
 for tx in fixture['transaction_ids']:
  cdp.js('Array.from(document.querySelectorAll("[data-bank-transactions] a[data-premium-nav]")).find(a=>new URL(a.href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)+').click();true');wait('new URL(location.href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)+' && !document.querySelector(".premium-shell-loading") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
  check('switch_preserves_unfiltered_totals_'+str(fixture['transaction_ids'].index(tx)),counts()=={'matched':1,'review':1,'unmatched':1})
 cdp.js('document.querySelector(".wb-search select[name=matching_status]").value="UNMATCHED";document.querySelector(".wb-search").requestSubmit();true');wait('new URL(location.href).searchParams.get("matching_status")==="UNMATCHED" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('status_filter_changes_list_but_not_kpi_denominator',counts()=={'matched':1,'review':1,'unmatched':1} and cdp.js('document.querySelectorAll("[data-bank-transactions] tr[data-transaction-status]").length===1'))
 cdp.js('document.querySelector(".bank-summary-link").click();true');wait('new URL(location.href).searchParams.get("tab")==="Bank-to-GL" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('difference_link_opens_original_verified_comparison',cdp.js('document.body.innerText.includes("Mutasi GL") && document.body.innerText.includes("75000.0000") && new URL(location.href).searchParams.get("statement_snapshot_id")!==null'))
 check('no_runtime_js_errors',not errors)
 check('no_financial_or_automation_posts',all(x['method'] in ['GET','HEAD'] or x['path'] in ['/login','/context/source'] for x in result['requests']))
 result['proof']=php("$sid="+str(fixture['source_ids'][0])+";echo json_encode(['cases'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',$sid)->count(),'allocations'=>App\\Models\\BankAllocation::where('sap_data_source_id',$sid)->count(),'automation_event'=>app(App\\Services\\Reconciliation\\BankMatchingAutomation::class)->policy()['event']->id??null,'reference_event'=>app(App\\Services\\Reconciliation\\BankReferenceException::class)->current()['event_id']??null]);")
 check('financial_state_and_global_policies_unchanged',result['proof']['cases']==0 and result['proof']['allocations']==0 and result['proof']['automation_event']==fixture['automation_event'] and result['proof']['reference_event']==fixture['reference_event'])
except Exception as e:failure=type(e).__name__+': '+str(e)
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
  try:result['qa_retired']=php("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
  except Exception:result['qa_retired']=False
 result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None);(OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps({'failure':failure,'checks_passed':sum(x['passed'] for x in result['checks']),'checks_failed':sum(not x['passed'] for x in result['checks']),'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}),flush=True)
 if failure or any(not x['passed'] for x in result['checks']) or not result.get('qa_retired'):raise SystemExit(1)
