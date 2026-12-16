import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/parsing-recurrence/2026-12-14'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-parsing-recurrence-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[]
def check(name,passed):
    checks.append({'name':name,'passed':bool(passed)})
    if not passed:raise RuntimeError(name)
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    c.call('Page.enable');c.call('Runtime.enable')
    c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    for id,score in [('43475295',100),('91956e6d',100),('b0fa989c',100),('f73baeeb',100)]:
        html=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/f'{id}.html').read_text(encoding='utf8'),flags=re.S|re.I)
        for width in [1440,390]:
            prefix=f'{id}-{width}'
            c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
            c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
            for _ in range(100):
                if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
                time.sleep(.05)
            check(prefix+'_styles',c.js('document.querySelectorAll("link[rel=stylesheet]").length>2 && [...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
            check(prefix+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            check(prefix+'_parsing_complete',c.js('document.querySelector("[data-parse-bar]").value')==100)
            check(prefix+'_validation',c.js('document.querySelector("[data-validation-bar]").value')==score)
            check(prefix+'_date_policy',c.js('document.querySelector("[name=\\"mapping[date_order]\\"]").value')=='dmy')
            check(prefix+'_period_form',c.js('!!document.querySelector("[data-csv-period-confirmation]")')==(score==92))
            check(prefix+'_uploaded_period_primary',c.js('!!document.querySelector("[data-upload-period-summary]")')==(id in ['b0fa989c','f73baeeb']))
            check(prefix+'_approve_disabled',c.js('[...document.querySelectorAll("form[action*=approve] button")].every(b=>b.disabled)'))
            c.js('document.querySelector(".ops-parser-grid").scrollIntoView({block:"start"})')
            c.js('document.querySelectorAll("td").forEach(e=>e.style.filter="blur(4px)")')
            (OUT/f'{prefix}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    html=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/'upload.html').read_text(encoding='utf8'),flags=re.S|re.I)
    for width in [1440,390]:
        prefix=f'upload-{width}'
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
        c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
        for _ in range(100):
            if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
            time.sleep(.05)
        check(prefix+'_start_required',c.js('document.querySelector("[name=period_start]").required'))
        check(prefix+'_end_required',c.js('document.querySelector("[name=period_end]").required'))
        check(prefix+'_no_default_financial_date',c.js('document.querySelector("[name=period_start]").value==="" && document.querySelector("[name=period_end]").value===""'))
        check(prefix+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        c.js('document.querySelector("[data-upload-period]").scrollIntoView({block:"center"});document.querySelectorAll("td").forEach(e=>e.style.filter="blur(4px)")')
        (OUT/f'{prefix}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    (OUT/'browser-checks.json').write_text(json.dumps({'checks':checks,'provenance':'Masked actual authorized Blade; native Chrome at1440/390. Scripts removed; no business POST/approval or logged-in business UAT.'},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    resolved=profile.resolve()
    if resolved.parent==Path(tempfile.gettempdir()).resolve() and resolved.name.startswith('faros-parsing-recurrence-'):shutil.rmtree(resolved,ignore_errors=True)
