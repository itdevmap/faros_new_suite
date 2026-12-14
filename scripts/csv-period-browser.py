"""Read-only actual upload-history evidence; normal login, isolated own browser."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/csv-period/2026-12-12/browser';OUT.mkdir(parents=True,exist_ok=True)
URL='http://127.0.0.1:8871';REQUESTS=[];ERRORS=[]
result={'checks':[],'scope':'Production upload history GET; owned login/global-context only, no financial POST'}
browser=cdp=None
try:
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
 nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method')=='Runtime.exceptionThrown':\n                ERRORS.append('runtime_exception')")
 exec(compile(src,'<existing-owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-intake-recovery-'))
 chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
 def wait(expr,timeout=45):
  start=time.monotonic()
  while time.monotonic()-start<timeout:
   try:
    if cdp.js(expr):return
   except RuntimeError:pass
   time.sleep(.15)
  raise RuntimeError('UI_READINESS_TIMEOUT')
 def check(name,value):
  result['checks'].append({'name':name,'passed':bool(value)})
  if not value:raise RuntimeError(name)
 cdp.call('Page.navigate',{'url':URL+'/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(os.environ['FAROS_UI_QA_EMAIL'])+";document.querySelector('#password').value="+json.dumps(os.environ['FAROS_UI_QA_PASSWORD'])+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value="sap:2";f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==="sap:2" && document.querySelector("#premium-shell")?.dataset.ready==="true" && !document.querySelector(".premium-shell-loading")')
 cdp.call('Page.navigate',{'url':URL+'/workspace/statements?tab=Riwayat&mode=operational&environment=Production'})
 wait('document.querySelectorAll("[data-scan-row]").length>=2 && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('production_scope_applied',cdp.js('document.querySelector("[data-global-source]").elements.source_choice.value==="sap:2"'))
 check('actual_account4_7rows13checks100',cdp.js('(()=>{const r=[...document.querySelectorAll("[data-scan-row]")].find(e=>e.textContent.includes("90a5e2a8"));return r.querySelector("[data-parse-count]").textContent.includes("7/7")&&r.querySelector("[data-validation-count]").textContent.includes("13/13")&&r.querySelector("[data-validation-percent]").textContent.includes("100%")})()'))
 check('history_separates_content_and_confirmed_period',cdp.js('(()=>{const r=[...document.querySelectorAll("[data-scan-row]")].find(e=>e.textContent.includes("90a5e2a8"));return r.querySelector("[data-content-state]").textContent.includes("Valid")&&r.querySelector("[data-period-state]").textContent.includes("Konfirmasi periode unduhan tercatat")&&!r.querySelector("[data-confirm-period-link]").checkVisibility()})()'))
 for label,w,h in [('desktop',1672,941),('mobile',390,844)]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':False});time.sleep(.5)
  cdp.js('window.scrollTo(0,0);true')
  shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False});(OUT/(label+'.png')).write_bytes(base64.b64decode(shot['data']))
  check(label+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.js('[...document.querySelectorAll("[data-scan-row]")].find(e=>e.textContent.includes("90a5e2a8")).scrollIntoView({block:"center"});true');time.sleep(.3)
 shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False});(OUT/'history-details.png').write_bytes(base64.b64decode(shot['data']))
 cdp.call('Page.navigate',{'url':URL+'/workspace/statements?tab=Spreadsheet%20Mapping&mode=operational&environment=Production&import_id=90a5e2a8-edb3-4c44-a464-62ba166653bf'})
 wait('!!document.querySelector("[data-csv-period-confirmation]") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('confirmed_period_form_values_persist',cdp.js('document.getElementsByName("mapping[period][start]")[0].value==="2026-12-01"&&document.getElementsByName("mapping[period][end]")[0].value==="2026-12-10"'))
 check('confirmation_not_prechecked',cdp.js('!document.querySelector("[data-csv-period-confirmation] input[type=checkbox]").checked'))
 check('original_and_supplement_provenance_clear',cdp.js('document.querySelector("[data-period-provenance]").textContent.includes("bukan header yang terbaca dari CSV")'))
 check('date_order_retained',cdp.js('document.getElementsByName("mapping[date_order]")[0].value==="dmy"'))
 # Exercise native details, without submitting any financial/parse form.
 cdp.js('document.querySelector("#csv-period-confirmation summary").click();true')
 for label,w,h in [('desktop-form',1672,941),('mobile-form',390,844)]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':False});time.sleep(.3)
  cdp.js('document.querySelector("#csv-period-confirmation").scrollIntoView({block:"start"});window.scrollBy(0,-20);true')
  check(label+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
  # Capture only the form itself to keep transaction narratives out of evidence.
  bounds=cdp.js('JSON.stringify((()=>{const r=document.querySelector("#csv-period-confirmation").getBoundingClientRect();return{x:r.left+scrollX,y:r.top+scrollY,width:r.width,height:r.height,scale:1}})())')
  shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':True,'clip':json.loads(bounds)});(OUT/(label+'.png')).write_bytes(base64.b64decode(shot['data']))
 check('no_javascript_exceptions',not ERRORS)
 result['failure']=None
except Exception as error:
 result['failure']=type(error).__name__+':'+str(error)[:80]
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 result['javascript_errors']=ERRORS;result['own_browser_stopped']=browser is None or browser.poll() is not None
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
 print(json.dumps({'checks':len(result['checks']),'failure':result.get('failure'),'own_browser_stopped':result['own_browser_stopped']}))
 if result.get('failure'):raise SystemExit(1)
