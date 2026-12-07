"""Static capture of actual Blade output; no browser session or finance POST."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-context-refresh/2026-11-23';REQUESTS=[];ERRORS=[]
p=subprocess.run(['php','-d','memory_limit=512M',str(ROOT/'scripts/bank-context-refresh-preview.php')],cwd=ROOT/'faros-app',capture_output=True,timeout=120,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
if p.returncode or b'data-recommendation' not in p.stdout:raise RuntimeError('Actual Blade preview failed; private process output withheld')
html=p.stdout.decode('utf-8');import re
html=re.sub(r'<script\b[^>]*>.*?</script\s*>','',html,flags=re.S|re.I)
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text());exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-context-preview-'));b=None
try:
 b=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False});frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':html});time.sleep(2)
 time.sleep(.3)
 clip=c.js('(()=>{const b=document.querySelector("[data-recommendation]").getBoundingClientRect();return {x:b.x,y:b.y+scrollY,width:b.width,height:b.height,scale:1}})()');(OUT/'candidate-actual-blade.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','clip':clip,'captureBeyondViewport':True})['data']))
 (OUT/'screenshot-provenance.json').write_text(json.dumps({'kind':'Actual local Blade candidate component via CLI, static Chromium screenshot at 680px width','authenticated_browser':False,'scripts_removed':True,'financial_forms_submitted':False,'private_bank_description_redacted':True,'screenshot':'candidate-actual-blade.png'},indent=2));c.call('Browser.close')
finally:
 if b:
  try:b.wait(timeout=10)
  except subprocess.TimeoutExpired:b.terminate();b.wait(timeout=10)
