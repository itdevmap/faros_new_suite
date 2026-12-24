"""Full premium -> control -> operations -> weekly bootstrap, with controlled GET status responses.
Actual authorized Blade and actual repository assets; no direct mount shortcuts, financial POST or SAP.
"""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.parse,urllib.request,zipfile,threading
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from email.parser import BytesParser
from email.policy import default
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-inline-ar-ap/2026-12-18'
PRIVATE=ROOT/'faros-app/storage/app/private/weekly-inline-ar-ap-qa'
REQUESTS=[];ERRORS=[];checks=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
state={'gets':[],'posts':[]}
class Handler(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def send(self,body,kind,status=200):
        self.send_response(status);self.send_header('Content-Type',kind);self.send_header('Cache-Control','no-store');self.end_headers();self.wfile.write(body)
    def do_POST(self):
        if urllib.parse.urlsplit(self.path).path!='/capital/weekly/save/weekly_plan':self.send(b'Blocked','text/plain',403);return
        raw=self.rfile.read(int(self.headers['Content-Length']));mime=BytesParser(policy=default).parsebytes(('Content-Type: '+self.headers['Content-Type']+'\r\nMIME-Version: 1.0\r\n\r\n').encode()+raw)
        values={part.get_param('name',header='content-disposition'):part.get_payload(decode=True).decode() for part in mime.iter_parts()}
        state['posts'].append(json.loads(values['plan_payload']))
        self.send(json.dumps({'id':'00000000-0000-4000-8000-000000000001','version':1,'revision':1,'url':BASE+'/workspace/working-capital'}).encode(),'application/json')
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
    if not value:
        print(json.dumps({'failure':name,'server_state':state,'ui':c.js('({indicator:document.querySelector("[data-weekly-save-state]")?.textContent,error:document.querySelector("[data-weekly-feedback]")?.textContent,boot:window.qaBootErrors,invalid:[...document.querySelectorAll("[data-invalid]")].map(x=>x.dataset.module)})')}));raise RuntimeError(name)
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
    for width in [1672,390]:
        state.update({'gets':[],'posts':[]})
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False})
        c.call('Page.navigate',{'url':BASE+'/workspace/working-capital'})
        check(str(width)+'_boot',until('document.querySelector("#premium-shell")?.dataset.ready==="true"'))
        check(str(width)+'_both_panels_without_click',c.js('document.querySelectorAll("[data-weekly-inline-invoices]").length===2&&[...document.querySelectorAll("[data-weekly-inline-invoices]")].every(x=>x.getBoundingClientRect().height>0)'))
        check(str(width)+'_both_before_company_table',c.js('[...document.querySelectorAll("[data-weekly-inline-invoices]")].every(x=>!!(x.compareDocumentPosition(document.querySelector(".wcw-company-panel"))&Node.DOCUMENT_POSITION_FOLLOWING))'))
        check(str(width)+'_single_inline_editor',c.js('document.querySelectorAll("[data-weekly-editor]").length===1&&!document.querySelector("[data-budget-drawer] [data-weekly-editor]")'))
        check(str(width)+'_drawer_stays_closed',c.js('document.querySelector("[data-budget-drawer]").hidden'))
        check(str(width)+'_no_ar_ap_open_buttons',c.js('document.querySelectorAll("[data-weekly-planning-form] button[name=invoice_module]").length===0'))
        check(str(width)+'_no_automatic_financial_post',len(state['posts'])==0)
        for module in ['ar','ap']:
            c.js('document.querySelector('+json.dumps('[data-weekly-inline-invoices="'+module+'"]')+').scrollIntoView({block:"center"});true');capture('inline-'+module+'-'+str(width)+'.png')
        c.js('(async()=>{const m=await import("/js/working-capital-money.js");m.setAmountInput(document.querySelector(`[data-weekly-inline-invoices="ar"] [data-field=amount]`),"1000.1250");m.setAmountInput(document.querySelector(`[data-weekly-inline-invoices="ap"] [data-field=amount]`),"2000.2500");document.querySelector(`[data-weekly-inline-invoices="ar"] [data-weekly-invoice-all]`).click();return true})()')
        check(str(width)+'_ar_select_all_does_not_select_ap',c.js('!document.querySelector(`[data-weekly-inline-invoices="ap"] [data-field=checked]`).checked'))
        c.js('document.querySelector(`[data-weekly-inline-invoices="ap"] [data-field=checked]`).click();true')
        check(str(width)+'_mixed_draft_saved',until('document.querySelector("[data-weekly-save-state]").textContent.includes("Draft tersimpan")'))
        saved=state['posts'][-1]['selections'];check(str(width)+'_single_payload_both_modules',sorted((x['module'],x['amount']) for x in saved)==[('ap','2000.2500'),('ar','1000.1250')])
        c.js('const input=document.querySelector("[data-weekly-invoice-filter] input[name=search]");input.value="QA";input.dispatchEvent(new Event("input",{bubbles:true}));true')
        check(str(width)+'_search_completes',until('document.querySelector("[data-weekly-search-status]").textContent.includes("invoice sesuai filter")'))
        check(str(width)+'_other_module_selection_survives_search',c.js('document.querySelector(`[data-weekly-inline-invoices="ap"] [data-field=checked]`).checked&&document.querySelector(`[data-weekly-inline-invoices="ar"] [data-field=checked]`).checked'))
        check(str(width)+'_no_duplicate_save_on_search',len(state['posts'])==1)
        check(str(width)+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(str(width)+'_no_boot_errors',not c.js('window.qaBootErrors.length'))
        results.append({'width':width,'payload_modules':sorted(x['module'] for x in saved),'fixture_save_count':len(state['posts']),'gets':state['gets']})
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Native Chrome complete premium/control/weekly module tree; actual isolated Testing Blade and actual assets. Dedicated loopback fixture GET and synthetic draft POST response never reach app/SAP. Mixed native persistence tested separately in native-tests.txt. Not business UAT.','checks':checks,'scenarios':results},indent=2),encoding='utf8');print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    server.shutdown();server.server_close()
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-pending-bootstrap-'):shutil.rmtree(p,ignore_errors=True)
