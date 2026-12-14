"""Static actual authorized account labels, no login, upload, or form submission."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-account-last-six/2026-12-12'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-six-suffix-'));browser=None;checks=[]
try:
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
 for width,height in [(1366,900),(390,844)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':(ROOT/'.runtime/bank-account-last-six.html').read_text(encoding='utf8')})
  c.call('Runtime.evaluate',{'expression':"(()=>{const grid=document.querySelector('[data-ops-upload]').closest('.ops-grid');document.body.replaceChildren(grid);document.body.className='v3-operations v3-statements';document.head.insertAdjacentHTML('beforeend','<style>*{box-sizing:border-box}.ops-grid{min-width:0}.ops-grid>*{min-width:0}.control-scroll{max-width:100%}</style>');const s=document.querySelector('[name=bank_account_id]');s.size=Math.min(s.options.length,10);document.body.insertAdjacentHTML('afterbegin','<p>Actual authorized upload components; static capture. Account selector expanded for label inspection.</p>')})()"});time.sleep(.7)
  data=c.call('Runtime.evaluate',{'expression':"JSON.stringify({options:document.querySelector('[name=bank_account_id]').options.length-1,sixSuffixes:[...document.querySelector('[name=bank_account_id]').options].slice(1).every(o=>/••••.{6} ·/.test(o.textContent)),overflow:document.documentElement.scrollWidth>innerWidth})",'returnByValue':True})
  checks.append({'width':width,**json.loads(data['result']['value'])});(OUT/f'upload-accounts-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 (OUT/'screenshot-checks.json').write_text(json.dumps({'kind':'Actual rendered components, static Chromium, selector expanded only in QA DOM; not authenticated browser','forms_submitted':0,'checks':checks},indent=2));c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
print(json.dumps(checks))
