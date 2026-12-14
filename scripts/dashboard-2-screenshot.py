"""Inspect actual authorized Blade render in isolated Chrome; no finance POST or login mutation."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
ERRORS=[];REQUESTS=[]
OUT=ROOT/'docs/evidence/dashboard-2/2026-12-13'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>', 'exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-dashboard-2-'));browser=None;checks=[]
try:
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
 c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(1)
 for width,height in [(1672,941),(768,1024),(390,1000)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
  frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':(OUT/'actual-2026-12-10.html').read_text(encoding='utf8')});time.sleep(1)
  for _ in range(60):
   loaded=c.call('Runtime.evaluate',{'expression':"[...document.querySelectorAll('link[rel=stylesheet]')].every(x=>!!x.sheet)",'returnByValue':True})['result'].get('value')
   if loaded: break
   time.sleep(.25)
  c.call('Runtime.evaluate',{'expression':"document.fonts.ready.then(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))))",'awaitPromise':True})
  time.sleep(.6)
  mounted=c.call('Runtime.evaluate',{'expression':"import('http://127.0.0.1:8871/js/bank-consolidation.js').then(m=>m.mountBankConsolidation(document))",'awaitPromise':True})
  if 'exceptionDetails' in mounted: print(json.dumps(mounted),flush=True)
  def evaluate(expr):return c.call('Runtime.evaluate',{'expression':expr,'returnByValue':True})['result'].get('value')
  checks.append({'width':width,**json.loads(evaluate("JSON.stringify({kpis:document.querySelectorAll('.d2-kpi').length,overflow:document.documentElement.scrollWidth>innerWidth,contentAfterSidebar:innerWidth<761||document.querySelector('.d2').getBoundingClientRect().left>=document.querySelector('.v3-sidebar').getBoundingClientRect().right,companies:document.querySelectorAll('.d2-detail').length,referenceIllustration:!!document.querySelector('.v3-lighthouse'),missingNotZero:document.body.textContent.includes('N/A'),currency:document.body.textContent.includes('IDR'),moneyNotClipped:[...document.querySelectorAll('.d2-kpi strong')].every(x=>x.scrollWidth<=x.clientWidth+1)})"))})
  (OUT/f'dashboard-2-{width}-actual.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
  if width==1672:
   print(evaluate("JSON.stringify({workspace:document.querySelector('.v3-workspace')?.getBoundingClientRect().toJSON(),margin:getComputedStyle(document.querySelector('.v3-workspace')).marginLeft,main:document.querySelector('.v3-main').getBoundingClientRect().toJSON(),shell:document.querySelector('#premium-shell').className,d2:document.querySelector('.d2').getBoundingClientRect().toJSON(),card:document.querySelector('.d2-kpi').getBoundingClientRect().toJSON(),scroll:scrollX,header:document.querySelector('.d2-header').getBoundingClientRect().toJSON(),position:getComputedStyle(document.querySelector('.d2')).position,transform:getComputedStyle(document.querySelector('.d2')).transform})"),flush=True)
   initial=evaluate("document.querySelector('.d2-detail').hidden")
   evaluate("document.querySelector('[data-d2-company]').click()")
   expanded=evaluate("!document.querySelector('.d2-detail').hidden")
   evaluate("document.querySelector('[data-d2-expand]').click()")
   all_open=evaluate("[...document.querySelectorAll('.d2-detail')].every(r=>!r.hidden)")
   evaluate("document.querySelector('[data-d2-expand]').click()")
   collapsed=evaluate("[...document.querySelectorAll('.d2-detail')].every(r=>r.hidden)")
   checks.append({'interactions':{'initial_collapsed':initial,'expand_company':expanded,'expand_all':all_open,'collapse_all':collapsed}})
 (OUT/'visual-checks.json').write_text(json.dumps({'provenance':'Actual authorized full Blade output, isolated static Chromium inspection; not logged-in business UAT','checks':checks},indent=2));c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
print(json.dumps(checks))
