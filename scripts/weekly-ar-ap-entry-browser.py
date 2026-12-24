"""Full premium -> control -> operations -> weekly bootstrap, with controlled GET status responses.
Actual authorized Blade and actual repository assets; no direct mount shortcuts, financial POST or SAP.
"""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.parse,urllib.request,zipfile,threading
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-ar-ap-entry/2026-12-18'
PRIVATE=ROOT/'faros-app/storage/app/private/weekly-ar-ap-entry-qa'
REQUESTS=[];ERRORS=[];checks=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
state={'gets':[],'posts':0}
class Handler(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def send(self,body,kind,status=200):
        self.send_response(status);self.send_header('Content-Type',kind);self.send_header('Cache-Control','no-store');self.end_headers();self.wfile.write(body)
    def do_POST(self):
        state['posts']+=1;self.send(b'Financial requests disabled','text/plain',403)
    def do_GET(self):
        url=urllib.parse.urlsplit(self.path)
        if url.path=='/workspace/working-capital':
            values=urllib.parse.parse_qs(url.query);module=values.get('invoice_module',[''])[0];state['gets'].append(values)
            slug=module if module in ['ar','ap'] else 'landing'
            html=(PRIVATE/(slug+'.html')).read_text(encoding='utf8')
            html=html.replace('http://127.0.0.1:8871',BASE).replace('http://127.0.0.1:8872',BASE).replace('http://localhost',BASE)
            self.send(html.encode(),'text/html; charset=UTF-8');return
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
    for width,module in [(1672,'ar'),(1672,'ap'),(390,'ap')]:
        state.update({'gets':[],'posts':0})
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False})
        c.call('Page.navigate',{'url':BASE+'/workspace/working-capital'})
        check(str(width)+module+'_boot',until('document.querySelector("#premium-shell")?.dataset.ready==="true"'))
        check(str(width)+module+'_visible_entry',c.js('!!document.querySelector("[data-weekly-planning-entry]")'))
        check(str(width)+module+'_explicit_account_required',c.js('document.querySelector("[data-weekly-planning-form] select").required&&document.querySelector("[data-weekly-planning-form] select").value===""'))
        c.js('document.querySelector("[data-weekly-planning-entry]").scrollIntoView({block:"center"});true');capture('entry-'+str(width)+'-'+module+'.png')
        account=c.js('document.querySelector("[data-weekly-planning-form] select option:nth-child(2)").value')
        c.js('document.querySelector("[data-weekly-planning-form] select").value='+json.dumps(account)+';document.querySelector(`[data-weekly-planning-form] button[value="'+module+'"]`).click();true')
        check(str(width)+module+'_editor_visible',until('!!document.querySelector("[data-budget-drawer]:not([hidden]) [data-budget-edit-panel]:not([hidden])") and document.querySelector("[data-weekly-editor]")!==null'.replace(' and ',' && ')))
        check(str(width)+module+'_correct_catalog',c.js('document.querySelector("[data-weekly-invoice-results]").textContent.includes('+json.dumps('QA-'+module.upper()+'-001')+')'))
        last=state['gets'][-1]
        check(str(width)+module+'_url_scope',last.get('invoice_module')==[module] and last.get('drawer')==['edit'] and last.get('bank_account_id')==[account] and last.get('cutoff')==['2026-12-12'] and last.get('week_start')==['2026-12-14'] and last.get('environment')==['Testing'] and last.get('currency')==['IDR'])
        check(str(width)+module+'_account_focus_retained',c.js('document.querySelector("form:not([data-weekly-planning-form]) select[name=bank_account_id]").value=='+json.dumps(account)))
        check(str(width)+module+'_save_available',c.js('!!document.querySelector("[data-weekly-save]")'))
        check(str(width)+module+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(str(width)+module+'_no_financial_post',state['posts']==0)
        check(str(width)+module+'_no_boot_errors',not c.js('window.qaBootErrors.length'))
        capture('editor-'+str(width)+'-'+module+'.png');results.append({'width':width,'module':module,'navigation_scope':last,'posts':state['posts']})
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Native Chrome complete premium/control/weekly module tree, actual isolated Testing fixture Blade and actual assets. HTTP fixture serves selected catalog from recorded backend tests. No financial POST, no live SAP or business UAT claim.','checks':checks,'scenarios':results},indent=2),encoding='utf8');print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    server.shutdown();server.server_close()
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-pending-bootstrap-'):shutil.rmtree(p,ignore_errors=True)
