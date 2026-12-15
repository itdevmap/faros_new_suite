import ast, base64, json, os, re, shutil, subprocess, tempfile, time, urllib.request, sys
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/statement-upload-accounts/2026-12-14'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-upload-accounts-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[]
current='current' in sys.argv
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
    for source,count in ([(4,4)] if current else [(4,0),(3,5),(2,4)]):
        suffix='-current' if current else ''
        html=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/f'source-{source}{suffix}.html').read_text(encoding='utf8'),flags=re.S|re.I).replace('http://127.0.0.1:8872/','http://127.0.0.1:8871/')
        for width in [1440,390]:
            prefix=f'source-{source}{suffix}-{width}'
            c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
            c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
            for _ in range(100):
                if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):break
                time.sleep(.05)
            check(prefix+'_styles',c.js('document.querySelectorAll("link[rel=stylesheet]").length>2 && [...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
            check(prefix+'_account_count',c.js('document.querySelector("[name=bank_account_id]").options.length-1')==count)
            check(prefix+'_enabled_state',c.js('document.querySelector("[name=bank_account_id]").disabled')==(count==0))
            check(prefix+'_help_accessible',c.js('document.querySelector("[name=bank_account_id]").getAttribute("aria-describedby")==="upload-account-help" && !!document.getElementById("upload-account-help")'))
            check(prefix+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            if source==4:check(prefix+'_company_status',c.js('document.getElementById("upload-account-help").dataset.uploadAccountState')==('ready' if current else 'company_access_missing'))
            if source==4 or source==3:(OUT/f'{prefix}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    (OUT/('browser-checks-current.json' if current else 'browser-checks.json')).write_text(json.dumps({'provenance':'Masked authorized actual Blade, native Chrome at1440/390. Scripts removed, no form submission or business UAT.','checks':checks},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    resolved=profile.resolve()
    if resolved.parent==Path(tempfile.gettempdir()).resolve() and resolved.name.startswith('faros-upload-accounts-'):shutil.rmtree(resolved,ignore_errors=True)
