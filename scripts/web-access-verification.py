from pathlib import Path
import ast,base64,datetime,json,os,shutil,subprocess,tempfile,time,urllib.request,urllib.error
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/web-access-recovery/2026-12-18'
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
client=urllib.request.build_opener(NoRedirect)
checks=[]
for attempt in range(3):
    for path,expected in [('/login',200),('/up',200),('/css/faros.css',200),('/workspace/working-capital',302),('/closing',302)]:
        started=time.monotonic();body=b''
        try:
            with client.open('http://127.0.0.1:8871'+path,timeout=8) as r:status=r.status;body=r.read()
        except urllib.error.HTTPError as e:status=e.code
        passed=status==expected and (path!='/login' or b'FAROS' in body and b'name="_token"' in body)
        checks.append({'round':attempt+1,'path':path,'status':status,'seconds':round(time.monotonic()-started,3),'passed':passed})
        if not passed:raise RuntimeError('HTTP verification failed: '+path)
(OUT/'http-checks.json').write_text(json.dumps({'at_wib':datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).isoformat(),'checks':checks},indent=2),encoding='utf8')
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-web-recovery-'));browser_checks=[]
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    browser_checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
    for width in [1440,390]:
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False});c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'})
        for _ in range(150):
            if c.js('document.readyState==="complete" && !!document.querySelector("input[type=password]")'):break
            time.sleep(.05)
        check(f'{width}_login_rendered',c.js('document.body.textContent.includes("FAROS") && !!document.querySelector("input[type=password]")'))
        check(f'{width}_not_database_error',c.js('!document.body.textContent.includes("Koneksi data belum siap")'))
        check(f'{width}_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(f'{width}_login_form',c.js('!!document.querySelector("form[method=POST],form[method=post]")'))
        (OUT/f'login-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
    (OUT/'browser-checks.json').write_text(json.dumps({'provenance':'Actual anonymous local FAROS login in isolated native Chrome. No credentials, finance forms or SAP requests.','checks':browser_checks},indent=2),encoding='utf8')
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    resolved=profile.resolve()
    if resolved.parent==Path(tempfile.gettempdir()).resolve() and resolved.name.startswith('faros-web-recovery-'):shutil.rmtree(resolved,ignore_errors=True)
print(json.dumps({'http_checks':len(checks),'browser_checks':len(browser_checks),'passed':sum(x['passed'] for x in checks+browser_checks)}))
