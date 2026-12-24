"""Native Chrome visual/interaction evidence; read-only actual Blade, no financial POST."""
import ast,base64,json,os,re,shutil,subprocess,sys,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-budget-latency/2026-12-18'
PRIVATE=ROOT/'faros-app/storage/app/private/weekly-budget-latency-qa'
SYNTHETIC='synthetic' in sys.argv
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-budget-master-'));checks=[]
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
def wait(expression):
    for _ in range(150):
        if c.js(expression):return
        time.sleep(.05)
    raise RuntimeError(expression[:100])
def load(path):
    html=re.sub(r'<script\b(?![^>]*(?:data-weekly-state|data-budget-data))[^>]*>.*?</script>','',path.read_text(encoding='utf8'),flags=re.S|re.I).replace('http://127.0.0.1:8872/','http://127.0.0.1:8871/').replace('http://localhost/','http://127.0.0.1:8871/')
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
    wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    c.js('''window.qaPosts=[];window.fetch=async(url,options={})=>{qaPosts.push({url:String(url),method:options.method||"GET"});throw Error("Financial/network actions disabled in visual audit")};(async()=>{const m=await import("/js/weekly-workspace.js?qa-master-v1");m.mountWeeklyWorkspace(document);window.qaMounted=true;return true})()''')
    wait('window.qaMounted===true')
def capture(name):
    (OUT/name).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
    c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    for width in [1672,768,390]:
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False});c.js('window.qaMounted=false');load(PRIVATE/'budget.html')
        check(str(width)+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(str(width)+'_kmk_summary',c.js('document.querySelector("[data-kmk-summary]").textContent.includes("9.912.511.399,13")'))
        check(str(width)+'_signed_source_still_visible',c.js('document.querySelector("[data-kmk-summary]").textContent.includes("-9.912.511.399,13")'))
        check(str(width)+'_map_cash_not_negative',c.js('document.querySelector(`[data-budget-company-row="4"] [data-budget-open="opening"]`).textContent.includes("125.265.587,31")'))
        capture(f'budget-{width}-actual.png')
        c.js('document.querySelector(`[data-budget-company-row="4"] [data-budget-open="opening"]`).click();true')
        check(str(width)+'_drawer_both_cash_and_debt',c.js('document.querySelector("[data-budget-detail-content]").textContent.includes("KMK digunakan")&&document.querySelector("[data-budget-detail-content]").textContent.includes("9.912.511.399,13")'))
        capture(f'drawer-{width}-actual.png');c.js('document.querySelector("[data-budget-close]").click();true')
        check(str(width)+'_no_financial_request',c.js('qaPosts.length===0'))
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Native Chrome actual authorized budget Blade; no financial POST; no business UAT claim.','checks':checks},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-budget-master-'):shutil.rmtree(p,ignore_errors=True)
