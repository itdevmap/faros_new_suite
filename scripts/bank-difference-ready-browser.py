"""Native Chrome ESM regression; controlled JSON and accelerated polling, no finance writes."""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-difference-ready/2026-12-13'
ERRORS=[];REQUESTS=[];checks=[];browser=None;profile=None
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
def check(name,value):
 checks.append({'name':name,'passed':bool(value)});print(('PASS ' if value else 'FAIL ')+name,flush=True)
 if not value:raise RuntimeError(name)
try:
 profile=Path(tempfile.mkdtemp(prefix='faros-bank-difference-ready-'))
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
  raise RuntimeError('Browser timeout: '+expr)
 def reset():
  c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login?bank-ready='+str(time.monotonic())})
  wait('document.readyState==="complete" && !!document.querySelector("#email")')
 def mount(mode):
  reset()
  c.js("""(()=>{document.body.innerHTML='<div data-global-source data-source-revision="one"></div><main data-live-dashboard><div data-dashboard-display-pending data-dashboard-bank-revision="initial"><span data-dashboard-display-message>Pending bank component</span><button data-dashboard-display-retry hidden>Retry</button></div></main>';window.qa={calls:0,methods:[],aborts:0};window.nativeTimeout=window.setTimeout.bind(window);window.setTimeout=(fn,ms,...a)=>nativeTimeout(fn,ms===5000?5:ms,...a);return true})()""")
  c.js('qa.mode='+json.dumps(mode)+';true')
  c.js("""window.fetch=async(url,options={})=>{qa.calls++;qa.methods.push(options.method);if(qa.mode==='network')throw Error('controlled network failure');if(qa.mode==='hold')return await new Promise((resolve,reject)=>options.signal.addEventListener('abort',()=>{qa.aborts++;reject(Error('aborted'))},{once:true}));return {ok:true,redirected:false,headers:new Headers({'content-type':'application/json'}),json:async()=>({status:qa.mode==='bankonly'||qa.mode==='cold'&&qa.calls<3?'PREPARING':'READY',bank_pending:!['complete','bankonly'].includes(qa.mode),bank_revision:qa.mode==='bankonly'?'bank-complete':qa.mode==='progress'&&qa.calls>=40?'new-partial':qa.mode==='cold'&&qa.calls>=3?'first-partial':'initial'})}};import('/js/dashboard-display.js').then(m=>m.mountDashboardDisplay(document))""")
 mount('progress');wait('qa.calls>=32')
 check('ready_report_keeps_polling_same_pending_bank_revision_past_thirty_reads',c.js('qa.calls>30 && !document.querySelector("#email")'))
 wait('!!document.querySelector("#email")');check('changed_partial_bank_revision_refreshes_page',True)
 mount('complete');wait('!!document.querySelector("#email")');check('completed_bank_refreshes_ready_page',True)
 mount('cold');wait('!!document.querySelector("#email")');check('cold_to_ready_with_partial_bank_displays_available_report',True)
 mount('bankonly');wait('!!document.querySelector("#email")');check('bank_completion_refreshes_even_while_parent_is_preparing',True)
 mount('stable');wait('!document.querySelector("[data-dashboard-display-retry]").hidden')
 check('stable_pending_bank_does_not_reload_in_loop_and_stops_at_budget',c.js('qa.calls===120 && qa.methods.every(m=>m==="GET")'))
 c.js('qa.mode="complete";document.querySelector("[data-dashboard-display-retry]").click();true');wait('!!document.querySelector("#email")')
 check('retry_recovers_bounded_bank_polling',True)
 mount('network');wait('!document.querySelector("[data-dashboard-display-retry]").hidden')
 check('network_failure_offers_safe_retry',c.js('qa.calls===1'))
 c.js('qa.mode="complete";document.querySelector("[data-dashboard-display-retry]").click();true');wait('!!document.querySelector("#email")')
 check('network_retry_displays_completed_bank',True)
 mount('hold');wait('qa.calls===1');c.js('document.querySelector("[data-global-source]").dataset.sourceRevision="changed";true');wait('qa.aborts===1')
 check('source_change_cancels_old_bank_read',c.js('qa.calls===1'))
 mount('hold');wait('qa.calls===1');c.js('document.querySelector("[data-dashboard-display-pending]").remove();true');wait('qa.aborts===1')
 check('partial_navigation_cancels_old_bank_read',c.js('qa.calls===1'))
 mount('hold');wait('qa.calls===1');c.js('Object.defineProperty(document,"hidden",{configurable:true,value:true});document.dispatchEvent(new Event("visibilitychange"));true');wait('qa.aborts===1')
 check('hidden_tab_cancels_read_without_failure',c.js('document.querySelector("[data-dashboard-display-retry]").hidden'))
 c.js('qa.mode="complete";Object.defineProperty(document,"hidden",{configurable:true,value:false});document.dispatchEvent(new Event("visibilitychange"));true');wait('!!document.querySelector("#email")')
 check('visible_tab_resumes_bank_read',True)
 if (OUT/'actual.html').exists():
  reset()
  for width,height in [(1440,940),(390,1000)]:
   c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
   html=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/'actual.html').read_text(encoding='utf8'),flags=re.S|re.I)
   c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
   wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)');c.js('document.fonts.ready');time.sleep(.2)
   check(f'actual_{width}_bank_card_has_available_amount',c.js('!!document.querySelector("[data-bank-difference-kpi]") && !document.querySelector("[data-bank-difference-kpi]").textContent.includes("Belum tersedia")'))
   check(f'actual_{width}_historical_date_is_explicit',c.js('document.querySelector("[data-bank-difference-kpi]").textContent.includes("2026-12-10")'))
   check(f'actual_{width}_no_horizontal_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
   (OUT/f'actual-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 check('no_native_js_errors',not ERRORS)
finally:
 (OUT/'browser-checks.json').write_text(json.dumps({'provenance':'Native ESM controlled polling lifecycle with accelerated timers; actual authorized Blade static inspection if ready, not business UAT','checks':checks,'errors':ERRORS},indent=2),encoding='utf8')
 if browser:browser.terminate();browser.wait(timeout=10)
 if profile:shutil.rmtree(profile,ignore_errors=True)
