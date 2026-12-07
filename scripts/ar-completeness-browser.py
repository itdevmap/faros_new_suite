"""Owned actual-account browser. Credentials read once from non-echoing stdin, never persisted."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request,sys,getpass
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ar-completeness/2026-11-22/browser';OUT=OUT/'controls' if '--controls' in sys.argv else OUT;OUT.mkdir(parents=True,exist_ok=True)
REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<owned-transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-ar-completeness-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--incognito','--disk-cache-size=0','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
for _ in range(100):
 try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
 except (OSError,IndexError):time.sleep(.1)
pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
def wait(expr):
 for _ in range(1200):
  try:
   if cdp.js(expr):return
  except RuntimeError:pass
  time.sleep(.1)
 raise RuntimeError('Browser readiness timeout')
def nav(path):
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871'+path});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
def capture(name,width=1672,height=941):
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});cdp.js('scrollTo(0,0);true');time.sleep(.5)
 geometry=cdp.js('''(()=>{const r=s=>{const e=document.querySelector(s);if(!e)return null;const b=e.getBoundingClientRect();return {x:b.x,y:b.y,width:b.width,height:b.height}};return {viewport:[innerWidth,innerHeight],pageHeight:document.documentElement.scrollHeight,overflow:document.documentElement.scrollWidth>innerWidth,sidebar:r('.v3-sidebar'),topbar:r('.v3-topbar'),hero:r('.ar-heading'),kpis:r('.ar-kpis'),summary:r('.ar-summary-row'),work:r('.ar-work-grid'),bottom:r('.ar-bottom-grid'),panels:[...document.querySelectorAll('.ar-work-grid>.ar-card')].map(e=>({height:e.clientHeight,scrollHeight:e.scrollHeight})),ready:document.querySelector('#premium-shell')?.dataset.ready}})()''')
 # Display-only redaction, no data or amount mutation.
 cdp.js('''document.querySelectorAll('[data-ar-private]').forEach(e=>e.textContent='Customer terlindungi');document.querySelectorAll('.ar-invoice-list tbody tr').forEach(tr=>{const e=tr.querySelector('td:nth-child(2)>small:first-of-type');if(e)e.textContent='Customer terlindungi'});document.querySelectorAll('.ar-detail-facts dt').forEach(dt=>{if(dt.textContent==='Customer')dt.nextElementSibling.textContent='Customer terlindungi'});document.querySelectorAll('.ar-top-customer>span:nth-of-type(2)').forEach(e=>e.textContent='Customer terlindungi');document.querySelectorAll('select[name=card_hash] option').forEach((e,i)=>{if(i)e.textContent='Customer '+i});true''')
 (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 (OUT/(name+'.json')).write_text(json.dumps(geometry,indent=2),encoding='utf8');return geometry
try:
 print('AWAITING_CREDENTIALS_STDIN',flush=True);credentials=json.loads(getpass.getpass(""))
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(credentials['email'])+";document.querySelector('#password').value="+json.dumps(credentials['password'])+";document.querySelector('form').requestSubmit(document.querySelector('form button[type=submit]'));true");credentials.clear();wait('location.pathname==="/dashboard" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'sap:1'})}).then(()=>window.arContextReady=true);true");wait('window.arContextReady===true')
 nav('/workspace/ar?mode=operational&tab=Dashboard%20AR&cutoff=2026-11-18&currency=IDR');print(json.dumps({'baseline':capture('actual-before')}),flush=True)
 while True:
  try:
   c=json.loads(getpass.getpass(""))
   if c.get('action')=='stop':break
   if c.get('path'):nav(c['path'])
   elif c.get('action')=='reload':cdp.call('Page.reload',{'ignoreCache':True});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
   if c.get('action')=='js':print(json.dumps({'result':cdp.js(c['expression'])}),flush=True)
   else:print(json.dumps({'capture':capture(c.get('name','actual-after'),c.get('width',1672),c.get('height',941))}),flush=True)
  except Exception as e:print(json.dumps({'error':type(e).__name__}),flush=True)
finally:
 try:
  cdp.js('document.querySelector(\'form[action$="/logout"]\')?.requestSubmit();true');time.sleep(.3);cdp.call('Browser.close')
 except Exception:pass
 try:browser.wait(timeout=10)
 except subprocess.TimeoutExpired:browser.terminate()

