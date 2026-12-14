"""Static capture of actual Blade output; no browser session or finance POST."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request,urllib.parse
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/excel-auto/2026-12-12';REQUESTS=[];ERRORS=[]
html=(OUT/'synthetic-mapping.html').read_text(encoding='utf-8')
import re
for href in re.findall(r'<link[^>]*href="([^"<>]+)"[^>]*>',html):
 path=urllib.parse.urlparse(href).path.lstrip('/')
 if path.startswith('css/'):
  css=ROOT/'faros-app/public'/path
  if css.is_file(): html=html.replace('</head>','<style>'+css.read_text(encoding='utf-8')+'</style></head>')

tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text());exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-context-preview-'));b=None
try:
 b=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False});frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':html});time.sleep(2)
 time.sleep(.3)
 for label,width in [('desktop',1672),('mobile',390)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False})
  c.js("document.querySelector('[name=\"mapping[sheet]\"]').scrollIntoView({block:'center'});true");time.sleep(.4)
  (OUT/(label+'-excel-mapping.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 (OUT/'screenshot-provenance.json').write_text(json.dumps({'kind':'Server-rendered XLS Testing feature fixture, static Chromium capture','authenticated_browser':False,'scripts_removed':True,'financial_forms_submitted':False,'synthetic':True},indent=2));c.call('Browser.close')

finally:
 if b:
  try:b.wait(timeout=10)
  except subprocess.TimeoutExpired:b.terminate();b.wait(timeout=10)
