"""Render actual authorized summary HTML in isolated headless Chrome, no login or financial POST."""
import sys,ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/bank-movement-speed/2026-12-13'
SUFFIX='-partial' if '--partial' in sys.argv else ''
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-all-bank-summary-'));browser=None;checks=[]
try:
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
 for width,height in [(1366,900),(390,1000)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
  frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':(OUT/('partial-actual.html' if SUFFIX else 'actual.html')).read_text(encoding='utf8')});time.sleep(.5)
  d=c.call('Runtime.evaluate',{'expression':"JSON.stringify({accounts:document.querySelectorAll('[data-movement-account]').length,links:document.querySelectorAll('[data-movement-account] a').length,overflow:document.documentElement.scrollWidth>innerWidth,net:document.querySelector('[data-all-account-movement]').dataset.difference,scroll:document.querySelector('.bank-movement-accounts').scrollHeight>document.querySelector('.bank-movement-accounts').clientHeight})",'returnByValue':True})
  checks.append({'width':width,**json.loads(d['result']['value'])})
  (OUT/f'summary-{width}{SUFFIX}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':True})['data']))
 c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
(OUT/('visual-checks'+SUFFIX+'.json')).write_text(json.dumps(checks,indent=2))
print(json.dumps(checks))
