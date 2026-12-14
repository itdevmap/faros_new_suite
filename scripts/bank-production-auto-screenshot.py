"""Capture redacted actual display components after verified automatic finalization."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-production-auto-approval/2026-12-12'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-prod-approved-'));browser=None;checks=[]
try:
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
 for width,height in [(1672,1050),(390,844)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':(ROOT/'.runtime/bank-production-auto-components.html').read_text(encoding='utf8')});time.sleep(.7)
  r=c.call('Runtime.evaluate',{'expression':"JSON.stringify({finalCount:document.querySelector('[data-bank-finalized-count]')?.textContent,autoLabels:[...document.querySelectorAll('[data-bank-transactions] small')].filter(n=>n.textContent.includes('Disetujui otomatis')).length,manualAcceptButton:!!document.querySelector('[data-bank-accept-draft]'),overflow:document.documentElement.scrollWidth>innerWidth})",'returnByValue':True});checks.append({'width':width,**json.loads(r['result']['value'])})
  (OUT/f'approved-actual-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 (OUT/'screenshot-checks.json').write_text(json.dumps({'kind':'Actual authorized controller/Blade components; static Chromium, no authenticated browser; private counterparties redacted and selected-detail pane omitted','forms_submitted':0,'checks':checks},indent=2));c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
print(json.dumps(checks))
