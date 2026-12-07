"""Validate the changed Bank ES module in owned Chromium; no Node installation or finance action."""
import ast,hashlib,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/faros-v2/ar-reconciliation/evidence/phase-b/javascript-module.json';REQUESTS=[];ERRORS=[];browser=cdp=None;result={}
try:
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'];exec(compile(ast.unparse(ast.Module(body=nodes,type_ignores=[])),'<owned-js-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-ar-js-owned-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe';browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));cdp.call('Page.enable');cdp.call('Runtime.enable');cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'})
 deadline=time.monotonic()+30
 while not cdp.js('document.readyState==="complete" && location.pathname==="/login"'):
  if time.monotonic()>deadline:raise RuntimeError('Public asset origin timeout')
  time.sleep(.1)
 cdp.js("import('/js/bank-multiple-allocation.js?syntax=ar-phase-b').then(m=>window.arModuleCheck={syntax:true,exact:String(m.rawMoney('106950.0000')),localized:String(m.inputMoney('106.950,0000')),invalid:m.rawMoney('1e6')===null}).catch(()=>window.arModuleCheck={syntax:false});true")
 deadline=time.monotonic()+30
 while not cdp.js('!!window.arModuleCheck'):
  if time.monotonic()>deadline:raise RuntimeError('Module import timeout')
  time.sleep(.1)
 result=cdp.js('window.arModuleCheck');result['passed']=result['syntax'] and result['exact']=='1069500000' and result['localized']=='1069500000' and result['invalid'];result['sha256']=hashlib.sha256((ROOT/'faros-app/public/js/bank-multiple-allocation.js').read_bytes()).hexdigest();result['method']='Chromium ES module import plus exact BigInt money probes; public asset only, init/action functions not invoked'
except Exception as e:result={'passed':False,'failure':type(e).__name__}
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 result['owned_browser_stopped']=browser is None or browser.poll() is not None;OUT.write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps(result));raise SystemExit(0 if result.get('passed') and result['owned_browser_stopped'] else 1)
