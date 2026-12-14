"""Static rendering of actual synthetic Testing Blade; no business mutations."""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ar-matched-approval/2026-12-14'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
checks=[];profile=Path(tempfile.mkdtemp(prefix='faros-ar-approval-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
 checks.append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError(name)
try:
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 c.call('Page.enable');c.call('Runtime.enable')
 c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'})
 time.sleep(.5)
 html=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/'testing-approved.html').read_text(encoding='utf8'),flags=re.S|re.I)
 html=html.replace('http://127.0.0.1:8872','http://127.0.0.1:8871').replace('http://localhost','http://127.0.0.1:8871')
 for width,height in [(1440,1100),(390,1000)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
  c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
  for _ in range(100):
   if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
   time.sleep(.05)
  time.sleep(.2)
  check(f'{width}_styles_loaded',c.js('document.querySelectorAll("link[rel=stylesheet]").length>5 && [...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
  check(f'{width}_approval_completed_explained',c.js('document.body.textContent.includes("Pemeriksaan otomatis selesai.")'))
  check(f'{width}_approved_history_available',c.js('document.body.textContent.includes("Approved FAROS") && document.body.textContent.includes("Lihat bukti")'))
  check(f'{width}_no_duplicate_manual_draft',c.js('!document.querySelector("#ar-draft-review")'))
  check(f'{width}_no_false_full_gl_comparison',c.js('document.body.textContent.includes("Saldo SAP tidak dihitung ulang")'))
  check(f'{width}_no_horizontal_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
  c.js('document.querySelector("[data-ar-automatic-review]").scrollIntoView({block:"start"});true')
  (OUT/f'testing-approved-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 if (OUT/'testing-blocked.html').exists():
  held=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/'testing-blocked.html').read_text(encoding='utf8'),flags=re.S|re.I).replace('http://127.0.0.1:8872','http://127.0.0.1:8871')
  for width,height in [(1440,1100),(390,1000)]:
   c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
   c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':held})
   for _ in range(100):
    if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
    time.sleep(.05)
   c.js('document.querySelector("[data-ar-automatic-review] details").open=true;document.querySelector("[data-ar-automatic-review]").scrollIntoView({block:"start"});true')
   check(f'{width}_held_styles_loaded',c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
   check(f'{width}_held_group_explained',c.js('document.querySelector("[data-ar-automatic-review] details").textContent.includes("kelompok tertahan")'))
   check(f'{width}_required_role_explained',c.js('document.querySelector("[data-ar-automatic-review] details").textContent.includes("peran yang diwajibkan kebijakan approval perusahaan")'))
   check(f'{width}_held_no_generic_error',c.js('!document.querySelector("[data-ar-automatic-review] details").textContent.includes("Proses belum berhasil")'))
   check(f'{width}_held_no_horizontal_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
   (OUT/f'testing-blocked-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
finally:
 (OUT/'browser-checks.json').write_text(json.dumps({'provenance':'Native Chrome static rendering of synthetic Testing fixture Blade, no business UAT or Production dummy data','checks':checks},indent=2),encoding='utf8')
 browser.terminate();browser.wait(timeout=10)
 assert profile.resolve().parent==Path(tempfile.gettempdir()).resolve() and profile.name.startswith("faros-ar-approval-")
 shutil.rmtree(profile,ignore_errors=True)
print(json.dumps({'checks':len(checks),'passed':all(x['passed'] for x in checks)}))
