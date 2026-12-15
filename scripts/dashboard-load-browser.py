import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-load-investigation/2026-12-14'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-dashboard-load-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[]
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    c.call('Page.enable');c.call('Runtime.enable')
    c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    for mode in ['monitoring','d2']:
        html=(OUT/f'{mode}-masked.html').read_text(encoding='utf8')
        for width in [1440,390]:
            prefix=f'{mode}-{width}'
            c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
            c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
            for _ in range(100):
                if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
                time.sleep(.05)
            check(prefix+'_styles',c.js('document.querySelectorAll("link[rel=stylesheet]").length>2 && [...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
            check(prefix+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            check(prefix+'_main',c.js('!!document.querySelector("main")'))
            check(prefix+'_scripts_removed',c.js('document.querySelectorAll("script").length===0'))
            check(prefix+'_csrf_masked',c.js('[...document.querySelectorAll("input[name=_token]")].every(x=>x.value==="REDACTED")'))
            if mode=='d2':
                check(prefix+'_monetary_result',c.js('document.querySelector(".d2-kpis").textContent.includes("Rp")'))
                check(prefix+'_company_rows',c.js('document.querySelectorAll(".d2-company-row").length')>0 if c.js('!!document.querySelector(".d2-company-row")') else c.js('document.querySelectorAll("[data-d2-company]").length>0'))
            else:
                check(prefix+'_monitoring',c.js('document.body.textContent.includes("Monitoring Rekening")'))
                check(prefix+'_period',c.js('!!document.querySelector("[data-bank-monitoring-period]")'))
            (OUT/f'{prefix}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    (OUT/'browser-checks.json').write_text(json.dumps({'checks':checks,'provenance':'Actual authorized masked Blade, native Chrome 1440/390. Scripts removed; no business POST or logged-in business UAT.'},indent=2),encoding='utf8')
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    resolved=profile.resolve()
    if resolved.parent==Path(tempfile.gettempdir()).resolve() and resolved.name.startswith('faros-dashboard-load-'):shutil.rmtree(resolved,ignore_errors=True)
