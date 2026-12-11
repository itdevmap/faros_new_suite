"""Read-only actual upload-history evidence; normal login, isolated own browser."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/intake-recovery/2026-12-11/browser';OUT.mkdir(parents=True,exist_ok=True)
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
 check('production_source_applied',cdp.js('document.querySelector("[data-global-source]").elements.source_choice.value==="sap:2"'))
 check('both_original_uploads_visible',cdp.js('document.body.textContent.includes("90a5e2a8")&&document.body.textContent.includes("fc2ce206")'))
 result['rows']=json.loads(cdp.js('JSON.stringify([...document.querySelectorAll("[data-scan-row]")].map(r=>({prefix:r.querySelector("td").textContent.match(/#[a-f0-9]{8}/)?.[0],security:r.querySelector("[data-ops-status]")?.textContent,parser:r.querySelector("[data-parser-status]")?.textContent})))'))
 check('actual_scans_clean',all(r['security']=='Bersih' for r in result['rows']))
 check('actual_parser_outcomes_visible',any('completed' in r['parser'] for r in result['rows']) and any('failed' in r['parser'] for r in result['rows']))
 for label,w,h in [('desktop',1672,941),('mobile',390,844)]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':False});time.sleep(.7)
  cdp.js('window.scrollTo(0,0);true')
  shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})
  (OUT/(label+'.png')).write_bytes(base64.b64decode(shot['data']))
  check(label+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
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
