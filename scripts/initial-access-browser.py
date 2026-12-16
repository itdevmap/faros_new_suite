import ast,base64,json,os,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/initial-access-recovery/2026-12-15'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-initial-access-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[]
def check(name,value):
 checks.append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError(name)
def ready(c,selector):
 for _ in range(160):
  if c.js(f'!!document.querySelector({json.dumps(selector)})'):return
  time.sleep(.05)
 raise RuntimeError('Page element unavailable')
try:
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.socket.settimeout(40);c.call('Page.enable');c.call('Runtime.enable')
 for width in [1440,390]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':900,'deviceScaleFactor':1,'mobile':False})
  c.call('Page.navigate',{'url':'http://127.0.0.1:8871/'});ready(c,'input[type=password]')
  check(f'login-{width}-redirect',c.js('location.pathname')=='/login');check(f'login-{width}-csrf',c.js('!!document.querySelector("input[name=_token]")'));check(f'login-{width}-no500',c.js('!document.body.textContent.includes("Status 500")'));check(f'login-{width}-no-overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
  (OUT/f'actual-login-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
  c.call('Page.navigate',{'url':'http://127.0.0.1:8871/dashboard?mode=operational'});ready(c,'input[type=password]');check(f'dashboard-{width}-auth-required',c.js('location.pathname')=='/login')
  for method in ['get','post']:
   html=(OUT/f'synthetic-{method}.html').read_text(encoding='utf8')
   c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html});ready(c,'[data-database-recovery]')
   for _ in range(60):
    if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
    time.sleep(.05)
   prefix=f'synthetic-{method}-{width}'
   check(prefix+'-no-overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'));check(prefix+'-no-form',c.js('document.querySelectorAll("form").length===0'));check(prefix+'-retry-rule',c.js('!!document.querySelector("[data-database-retry]")')==(method=='get'));check(prefix+'-no-internals',c.js('!document.body.textContent.includes("SQLSTATE") && !document.body.textContent.includes("3307")'))
   (OUT/f'{prefix}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
   if method=='get':
    c.js('document.querySelector("[data-database-retry]").click()');ready(c,'input[type=password]');check(prefix+'-manual-retry-restores-login',c.js('location.pathname')=='/login')
 print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
 (OUT/'browser-checks.json').write_text(json.dumps({'checks':checks,'provenance':'Actual unauthenticated local HTTP root/login/protected redirect. Synthetic stateless503GET/POST Blade; local DB was kept healthy. No user password, business POST, actual DB stop or business UAT.'},indent=2),encoding='utf8')
 browser.terminate()
 try:browser.wait(timeout=8)
 except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
 resolved=profile.resolve()
 if resolved.parent==Path(tempfile.gettempdir()).resolve() and resolved.name.startswith('faros-initial-access-'):shutil.rmtree(resolved,ignore_errors=True)
