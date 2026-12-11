"""Actual local SAP history via normal authorized login; credentials are environment-only."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request,urllib.parse
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/sap-large-sync/2026-12-10/browser';OUT.mkdir(parents=True,exist_ok=True)
URL='http://127.0.0.1:8871';REQUESTS=[];ERRORS=[]
email=os.environ['FAROS_UI_QA_EMAIL'];password=os.environ['FAROS_UI_QA_PASSWORD']
tag=os.environ.get('FAROS_UI_QA_TAG','actual')
result={'scope':'Actual source2 history; normal login and own global context only; no SAP/financial/sync POST','checks':[],'javascript_errors':[]}
browser=cdp=None
try:
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
 nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method')=='Runtime.exceptionThrown':\n                ERRORS.append('runtime_exception')")
 exec(compile(src,'<owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-large-sync-ui-'))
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
 cdp.js("document.querySelector('#email').value="+json.dumps(email)+";document.querySelector('#password').value="+json.dumps(password)+";document.querySelector('form').requestSubmit();true")
 password=None
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value="sap:2";f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==="sap:2" && document.querySelector("#premium-shell")?.dataset.ready==="true" && !document.querySelector(".premium-shell-loading")')
 cdp.call('Page.navigate',{'url':URL+'/workspace/sap?tab=Riwayat&source_id=2'})
 wait('!!document.querySelector(".sap-history") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('production_source_applied',cdp.js('document.querySelector("[data-global-source]").elements.source_choice.value==="sap:2"'))
 check('actual_retry_and_original_failed_visible',cdp.js('document.querySelector(".sap-history").textContent.includes("1228747b") && document.querySelector(".sap-history").textContent.includes("1b2d046d")'))
 result['history']=json.loads(cdp.js('JSON.stringify([...document.querySelectorAll(".sap-history tbody tr")].map(r=>({run_prefix:r.querySelector("td small")?.textContent,status:r.querySelector("[data-sap-status]")?.textContent,records:r.querySelector("[data-sap-count]")?.textContent,progress:r.querySelector("[data-sap-progress]")?.textContent})))'))
 if os.environ.get('FAROS_UI_QA_EXPECT_STATUS'):
  check('actual_retry_expected_status',any(row['run_prefix']=='1228747b' and row['status']==os.environ['FAROS_UI_QA_EXPECT_STATUS'] for row in result['history']))
 for width,height,label in [(1672,941,'desktop'),(390,844,'mobile')]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600})
  cdp.js('scrollTo(0,0);true');time.sleep(.2)
  (OUT/(tag+'-'+label+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
  check(label+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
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
 (OUT/(tag+'-results.json')).write_text(json.dumps(result,indent=2),encoding='utf8')
 print(json.dumps({'checks':len(result['checks']),'failure':result.get('failure'),'own_browser_stopped':result['own_browser_stopped']}))
 if result.get('failure'):raise SystemExit(1)
