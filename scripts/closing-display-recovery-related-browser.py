"""Full premium -> control -> operations -> weekly bootstrap, with controlled GET status responses.
Actual authorized Blade and actual repository assets; no direct mount shortcuts, financial POST or SAP.
"""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.parse,urllib.request,zipfile,threading
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/closing/2026-12-21/display-01/related-weekly-browser';OUT.mkdir(exist_ok=True)
PRIVATE=ROOT/'faros-app/storage/app/private/weekly-pending-bootstrap-qa'
READY=ROOT/'faros-app/storage/app/private/weekly-global-apply-qa/budget.html'
REQUESTS=[];ERRORS=[];checks=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
state={'case':'before','polls':0,'documents':0,'posts':0}
old=zipfile.ZipFile(ROOT/'docs/evidence/weekly-pending-bootstrap/2026-12-18/preimages.zip').read('faros-app/public/js/v3-shell.js')
class Handler(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def send(self,body,kind,status=200):
        self.send_response(status);self.send_header('Content-Type',kind);self.send_header('Cache-Control','no-store');self.end_headers();self.wfile.write(body)
    def do_POST(self):
        state['posts']+=1;self.send(b'Financial requests disabled','text/plain',403)
    def do_GET(self):
        url=urllib.parse.urlsplit(self.path)
        if url.path=='/workspace/working-capital':
            if 'application/json' in self.headers.get('Accept',''):
                state['polls']+=1
                if state['case']=='transport':self.send(b'Unavailable','text/plain',503);return
                value='WORKER_REQUIRED' if state['case']=='worker' else ('PREPARING' if state['polls']==1 else 'READY')
                self.send(json.dumps({'status':value}).encode(),'application/json');return
            state['documents']+=1
            html=(READY if state['polls']>=2 else PRIVATE/'pending.html').read_text(encoding='utf8')
            if state['case'] in ['before','optional']:
                html=re.sub(r'<button[^>]*data-v3-sidebar-toggle[^>]*>.*?</button>','',html,flags=re.S)
            html=html.replace('http://127.0.0.1:8871',BASE).replace('http://127.0.0.1:8872',BASE).replace('http://localhost',BASE)
            self.send(html.encode(),'text/html; charset=UTF-8');return
        if url.path=='/js/v3-shell.js' and state['case']=='before':self.send(old,'application/javascript');return
        public=(ROOT/'faros-app/public').resolve();path=(public/url.path.lstrip('/')).resolve()
        if public not in path.parents or not path.is_file():self.send(b'Not found','text/plain',404);return
        kind={'.js':'application/javascript','.css':'text/css','.svg':'image/svg+xml','.png':'image/png','.woff2':'font/woff2'}.get(path.suffix,'application/octet-stream')
        self.send(path.read_bytes(),kind)
server=ThreadingHTTPServer(('127.0.0.1',0),Handler);BASE='http://127.0.0.1:'+str(server.server_port)
threading.Thread(target=server.serve_forever,daemon=True).start()
profile=Path(tempfile.mkdtemp(prefix='faros-pending-bootstrap-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
def until(expression,seconds=12):
    deadline=time.monotonic()+seconds
    while time.monotonic()<deadline:
        if c.js(expression):return True
        time.sleep(.1)
    return False
def capture(name):
    (OUT/name).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
    c.call('Page.addScriptToEvaluateOnNewDocument',{'source':'window.qaBootErrors=[];addEventListener("error",e=>qaBootErrors.push({message:e.message,stack:e.error?.stack}));'})
    results=[]
    for case,width in [('before',1672),('fixed',1672),('fixed',390),('optional',1672),('worker',1672),('transport',1672)]:
        state.update({'case':case,'polls':0,'documents':0,'posts':0})
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False})
        c.call('Page.navigate',{'url':BASE+'/workspace/working-capital?case='+case+'&width='+str(width)})
        if case=='before':
            time.sleep(3)
            errors=c.js('window.qaBootErrors');check('before_boot_exception_reproduced',any('setAttribute' in e['message'] for e in errors));check('before_no_status_poll',state['polls']==0)
            capture('before-pending-1672.png');results.append({'case':case,'polls':state['polls'],'errors':errors});continue
        if case in ['worker','transport']:
            phrase='Worker display belum tersedia' if case=='worker' else 'Koneksi atau sesi belum tersedia'
            check(case+'_explicit_status',until('document.querySelector("[data-weekly-prepare-message]")?.textContent.includes('+json.dumps(phrase)+')'))
            check(case+'_no_silent_boot_failure',not c.js('window.qaBootErrors.length'))
            if case=='worker':
                time.sleep(3.5);check('worker_stops_polling',state['polls']==1)
            check(case+'_no_financial_request',state['posts']==0)
            results.append({'case':case,'polls':state['polls'],'documents':state['documents'],'posts':state['posts'],'errors':c.js('window.qaBootErrors')});continue
        check(case+str(width)+'_automatic_ready',until('!!document.querySelector("[data-budget-data]")&&!document.querySelector("[data-weekly-preparing]")'))
        check(case+str(width)+'_normal_boot_ready',until('document.querySelector("#premium-shell")?.dataset.ready==="true"'))
        check(case+str(width)+'_polled_then_reloaded',state['polls']>=2 and state['documents']>=2)
        check(case+str(width)+'_no_boot_errors',not c.js('window.qaBootErrors.length'))
        check(case+str(width)+'_no_financial_post',state['posts']==0)
        if case=='fixed':
            check(str(width)+'_sidebar_toggle_present',c.js('!!document.querySelector("[data-v3-sidebar-toggle]")'))
            c.js('document.querySelector("[data-v3-sidebar-toggle]").click();true')
            check(str(width)+'_sidebar_responds',c.js('document.querySelector("#premium-shell").classList.contains(innerWidth<761?"v3-mobile-open":"v3-collapsed")'))
            c.js('document.querySelector("[data-v3-sidebar-toggle]").click();true');capture('ready-'+str(width)+'-actual.png')
        results.append({'case':case,'width':width,'polls':state['polls'],'documents':state['documents'],'posts':state['posts'],'errors':c.js('window.qaBootErrors')})
    report={'provenance':'Actual Blade and complete production premium/control/operations module tree. Dedicated loopback fixture controls only GET readiness and forbids financial POST. Before uses exact preimage shell and preimage-equivalent missing toggle. Not live-session timing or business UAT.','checks':checks,'scenarios':results}
    (OUT/'browser.json').write_text(json.dumps(report,indent=2),encoding='utf8');print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    server.shutdown();server.server_close()
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-pending-bootstrap-'):shutil.rmtree(p,ignore_errors=True)
