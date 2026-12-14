"""Actual server-rendered display components, static Chromium; no login or form submission."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/bank-gl-consistency/2026-12-12'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-gl-consistency-'));browser=None
results=[]
try:
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
 c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
 for account,width,height in [(3,1672,1050),(4,1672,1050),(4,390,844)]:
  html=(ROOT/f'.runtime/bank-gl-consistency-account{account}.html').read_text(encoding='utf8')
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
  frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':html});time.sleep(.7)
  check=c.call('Runtime.evaluate',{'expression':"JSON.stringify({overflow:document.documentElement.scrollWidth>innerWidth,opening:!!document.querySelector('[data-gl-opening-bridge]'),closing:!!document.querySelector('[data-gl-closing-bridge]'),scope:!!document.querySelector('[data-gl-account-scope]'),gross_warning:!!document.querySelector('[data-gl-gross-warning]'),rows:document.querySelectorAll('[data-balance-account]').length,metric:document.querySelector('[data-summary-card=\"difference\"] h2')?.textContent})",'returnByValue':True})
  results.append({'account':account,'width':width,'checks':json.loads(check['result']['value'])})
  for section in ['overview','detail']:
   if section=='detail':c.call('Runtime.evaluate',{'expression':"document.querySelector('[data-gl-account-scope]').scrollIntoView()"});time.sleep(.1)
   (OUT/f'account{account}-{width}-{section}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 (OUT/'screenshot-checks.json').write_text(json.dumps({'kind':'Actual authorized SMA Production Blade components, static capture; not authenticated browser or business UAT','forms_submitted':0,'screenshots':results},indent=2))
 c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
print(json.dumps(results))
