"""Native Chrome rendering of the actual-data Blade component, not a logged-in Dashboard screenshot."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-bank-monitoring/2026-11-22'
REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-bank-monitor-component-'))
chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[]
try:
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable']:cdp.call(method)
 cdp.call('Page.navigate',{'url':(OUT/'actual-component.html').as_uri()})
 for _ in range(100):
  if cdp.js('document.readyState==="complete" && document.querySelectorAll(".v2-kpi").length===6'):break
  time.sleep(.1)
 values=cdp.js('[...document.querySelectorAll(".v2-kpi strong")].map(e=>e.textContent)')
 checks.append({'name':'Actual retained source KPI values','pass':values==['2','1','1','259','223','36'],'values':values})
 for width,height,name in [(1672,580,'actual-component-desktop'),(390,1050,'actual-component-mobile')]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
  checks.append({'name':f'No document overflow {width}','pass':cdp.js('document.documentElement.scrollWidth<=innerWidth')})
  (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':True})['data']))
 (OUT/'component-checks.json').write_text(json.dumps({'scope':'Component-only actual retained data; no logged-in user browser','checks':checks},indent=2),encoding='utf8')
 print(json.dumps(checks));cdp.call('Browser.close')
finally:
 try:browser.wait(timeout=10)
 except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
if not all(c['pass'] for c in checks):raise SystemExit(1)
