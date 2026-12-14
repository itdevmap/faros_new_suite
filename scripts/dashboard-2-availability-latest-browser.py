"""Native Chrome checks of actual read-only Blade and display refresh lifecycle.
Polling uses accelerated time and controlled JSON/network responses; no finance POST.
"""
import ast, base64, json, os, re, shutil, subprocess, tempfile, time, urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-2-availability/2026-12-14/latest';OUT.mkdir(exist_ok=True)
ERRORS=[];REQUESTS=[];checks=[];browser=None;profile=None
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
source=ast.unparse(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]))
source=source.replace("ERRORS.append(message['params']['exceptionDetails'].get('text', 'JavaScript error'))", "ERRORS.append({k:message['params']['exceptionDetails'].get(k) for k in ['text','url','lineNumber','exception']})")
exec(compile(source,'<transport>','exec'),globals())
def check(name,value):
 checks.append({'name':name,'passed':bool(value)})
 print(('PASS ' if value else 'FAIL ')+name,flush=True)
 if not value:raise RuntimeError(name)
try:
 profile=Path(tempfile.mkdtemp(prefix='faros-d2-loading-'))
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable']:c.call(method)
 def wait(expr,timeout=15):
  end=time.monotonic()+timeout
  while time.monotonic()<end:
   if c.js(expr):return
   time.sleep(.03)
  raise RuntimeError('Native browser wait: '+expr)
 def reset():
  c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login?d2-loading='+str(time.monotonic())})
  wait('document.readyState==="complete" && !!document.querySelector("#email")')
 reset()
 # Actual authenticated controller output, inspected as static authorized evidence.
 # Strip bootstrap scripts before document injection to avoid redeclaring the login
 # page's classic globals; load the owned ESM explicitly below.
 for width,height in [(1440,940),(390,1000)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
  frame=c.call('Page.getFrameTree')['frameTree']['frame']['id']
  c.call('Page.setDocumentContent',{'frameId':frame,'html':re.sub(r'<script\b[^>]*>.*?</script>', '', (OUT.parent/'actual-2026-12-10.html').read_text(encoding='utf8'), flags=re.S|re.I)})
  wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
  c.js('document.fonts.ready');time.sleep(.2)
  c.js("import('/js/bank-consolidation.js').then(m=>m.mountBankConsolidation(document))")
  check(f'actual_{width}_three_company_rows',c.js('document.querySelectorAll(".d2-detail").length===3'))
  check(f'actual_{width}_nine_accounts_and_provisional_balance',c.js('document.querySelectorAll(".d2-kpi strong")[3].textContent.trim()==="9" && document.querySelectorAll(".d2-kpi strong")[1].textContent.includes("17.595.440")'))
  check(f'actual_{width}_not_preparing_or_fabricated_verified_balance',c.js('!document.querySelector(".d2-pending") && document.querySelector(".d2-kpi strong").textContent.includes("1.133.378.166")'))
  check(f'actual_{width}_no_horizontal_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
  c.call('Page.bringToFront');c.js('new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))')
  (OUT/f'actual-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
  if width==1440:
   c.js('document.querySelector("[data-d2-expand]").click()')
   check('actual_account_drilldown_reveals_nine_rows',c.js('[...document.querySelectorAll(".d2-detail")].every(r=>!r.hidden) && document.querySelectorAll(".d2-detail tbody tr").length===10'))
 # Controlled native ESM lifecycle. Accelerate 5-second delays only.
 def mount(mode,limit=40):
  reset()
  c.js("""(()=>{document.body.innerHTML='<div data-global-source data-source-revision="one"></div><div id="premium-shell" aria-busy="false"><main data-bank-consolidation data-display-status="PREPARING"><span data-d2-message>Preparing</span><button data-d2-retry hidden>Retry</button></main></div>';window.qa={calls:0,methods:[],aborts:0};window.nativeTimeout=window.setTimeout.bind(window);window.setTimeout=(fn,ms,...a)=>nativeTimeout(fn,ms===5000?5:ms,...a);return true})()""")
  c.js('window.qa.mode='+json.dumps(mode)+';window.qa.limit='+str(limit)+';document.querySelector("[data-bank-consolidation]").dataset.displayRevision="old";'+('document.querySelector("[data-bank-consolidation]").dataset.displayStatus="REFRESHING";' if mode=='refreshing' else '')+'true')
  c.js("""window.fetch=async(url,options={})=>{qa.calls++;qa.methods.push(options.method||'GET');if(qa.mode==='network')throw Error('controlled network failure');if(qa.mode==='hold')return await new Promise((resolve,reject)=>{options.signal.addEventListener('abort',()=>{qa.aborts++;reject(Error('aborted'))},{once:true})});const status=qa.mode==='ready'&&qa.calls>=qa.limit?'READY':qa.mode==='failed'?'FAILED':qa.mode==='required'?'WORKER_REQUIRED':qa.mode==='refreshing'?'REFRESHING':'PREPARING';const revision=['partial','refreshing'].includes(qa.mode)?(qa.calls>=qa.limit?'new':'old'):undefined;return {ok:true,redirected:false,json:async()=>({status,revision})}};import('/js/bank-consolidation.js').then(m=>{window.mountD2=m.mountBankConsolidation;m.mountBankConsolidation(document);return true})""")
 for mode in ['partial','refreshing']:
  mount(mode,40);wait('qa.calls>=32')
  check(mode+'_unchanged_revision_keeps_polling',c.js('document.querySelector("[data-d2-retry]").hidden'))
  wait('!!document.querySelector("#email")')
  check(mode+'_changed_revision_reloads_without_waiting_for_all_gl',True)
 mount('ready',40);wait('qa.calls>=32')
 check('continues_after_legacy_thirty_attempt_limit',c.js('qa.calls>30 && document.querySelector("[data-d2-retry]").hidden'))
 wait('!!document.querySelector("#email")')
 check('ready_after_forty_reads_refreshes_page',True)
 mount('pending');wait('!document.querySelector("[data-d2-retry]").hidden')
 check('bounded_one_hundred_twenty_reads',c.js('qa.calls===120 && qa.methods.every(m=>m==="GET")'))
 c.js('qa.mode="ready";qa.limit=qa.calls+1;document.querySelector("[data-d2-retry]").click();true');wait('!!document.querySelector("#email")')
 check('retry_restarts_after_polling_limit',True)
 mount('network');wait('!document.querySelector("[data-d2-retry]").hidden')
 check('network_error_is_visible_and_retryable',c.js('qa.calls===1 && document.querySelector("[data-d2-message]").textContent.includes("Koneksi")'))
 c.js('qa.mode="ready";qa.limit=2;document.querySelector("[data-d2-retry]").click();true');wait('!!document.querySelector("#email")')
 check('retry_recovers_after_network_error',True)
 for state in ['failed','required']:
  mount(state);wait('!!document.querySelector("#email")');check(state+'_refreshes_to_explanatory_server_state',True)
 for cause in ['source','navigation','busy']:
  mount('hold');wait('qa.calls===1')
  expression={'source':'document.querySelector("[data-global-source]").dataset.sourceRevision="two"','navigation':'document.querySelector("[data-bank-consolidation]").remove()','busy':'document.querySelector("#premium-shell").setAttribute("aria-busy","true");document.body.append(document.createElement("i"))'}[cause]
  c.js(expression+';true');wait('qa.aborts===1')
  check(cause+'_change_aborts_pending_read',c.js('qa.calls===1'))
 mount('hold');wait('qa.calls===1')
 c.js('Object.defineProperty(document,"hidden",{configurable:true,value:true});document.dispatchEvent(new Event("visibilitychange"));true');wait('qa.aborts===1')
 check('hidden_tab_aborts_read_without_failure',c.js('document.querySelector("[data-d2-retry]").hidden'))
 c.js('qa.mode="pending";Object.defineProperty(document,"hidden",{configurable:true,value:false});document.dispatchEvent(new Event("visibilitychange"));true');wait('qa.calls>1')
 check('visible_tab_resumes_read',True)
 check('no_native_javascript_errors',not ERRORS)
finally:
 (OUT/'browser-checks.json').write_text(json.dumps({'provenance':'Native Chrome actual authorized Blade inspection plus accelerated controlled ESM polling/network lifecycle; no logged-in business UAT claim','checks':checks,'errors':ERRORS},indent=2),encoding='utf8')
 if browser:
  browser.terminate();browser.wait(timeout=10)
 if profile:shutil.rmtree(profile,ignore_errors=True)


