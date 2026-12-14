"""Canonical allocation partial + actual JS with synthetic transport/clock; no finance DB writes."""
import ast, base64, functools, http.server, json, os, shutil, subprocess, tempfile, threading, time, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1];APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/bank-snapshot-capacity/2026-12-13/browser';OUT.mkdir(parents=True,exist_ok=True)
FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PHP=shutil.which('php');REQUESTS=[];ERRORS=[]
result={'scope':'Synthetic transport and accelerated clock, canonical Blade partial/actual browser JS; no finance actions or DB writes','checks':[],'screenshots':[]}
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)});print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value:raise RuntimeError(name)

class Handler(http.server.SimpleHTTPRequestHandler):
    html=''
    def do_GET(self):
        if self.path=='/harness':
            self.send_response(200);self.send_header('Content-Type','text/html; charset=utf-8');self.end_headers();self.wfile.write(self.html.encode());return
        super().do_GET()
    def log_message(self,*args):pass

server=http.server.ThreadingHTTPServer(('127.0.0.1',0),functools.partial(Handler,directory=str(APP/'public')));port=server.server_address[1]
boot="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
code="Illuminate\\Support\\Facades\\URL::forceRootUrl('http://127.0.0.1:"+str(port)+"');request()->attributes->set('faros.context',['revision'=>'fixture-v1']);echo json_encode(view('workspace.pages.bank-workbench-allocation',['account'=>(object)['id'=>1,'currency_code'=>'IDR'],'snapshot'=>(object)['id'=>'11111111-1111-4111-8111-111111111111'],'selected'=>(object)['id'=>'22222222-2222-4222-8222-222222222222'],'cutoff'=>'2026-11-02','available'=>'200000.0000'])->render());"
p=subprocess.run([PHP,'-d','memory_limit=512M'],input=boot+code,text=True,cwd=APP,capture_output=True,creationflags=FLAGS,timeout=60)
if p.returncode:raise RuntimeError('Guarded view render failed')
partial=json.loads(p.stdout)
fixture_js=r"""
window.fixture={calls:[],pending:35,revision:'fixture-v1',hidden:false,mode:'normal',time:Date.now()};
Object.defineProperty(document,'hidden',{configurable:true,get:()=>fixture.hidden});
Date.now=()=>fixture.time;
const realTimer=window.setTimeout.bind(window);window.setTimeout=(fn,delay,...args)=>realTimer(fn,delay===2000?5:delay,...args);
window.fetch=async(url,options)=>{
 fixture.calls.push({url:String(url),method:options.method||'GET',body:options.body?String(options.body):null});
 if(fixture.mode==='timeout')throw new DOMException('Fixture timeout','TimeoutError');
 fixture.time+=fixture.mode==='limit'?601000:2000;
 const pending=fixture.mode==='limit'||fixture.pending-->0;
 return {status:pending?202:200,ok:!pending,json:async()=>pending?{pending:true,source_revision:fixture.revision}:{source_revision:fixture.revision,bank_remaining:'200000.0000',page:1,per_page:15,total:1,rows:[{id:'fixture-document',document:'IP-1200',type:'IP',family:'IncomingPayments',source_key:'20',date:'2026-11-01',currency:'IDR',partner_label:'Synthetic Customer',amount:'200000.0000',remaining:'200000.0000',gl_remaining:'200000.0000',gl_key:'2:0',role:'parent',unavailable:null}]} };
};
document.addEventListener('submit',e=>{e.preventDefault();fixture.submissions=(fixture.submissions||0)+1;});
"""
Handler.html='<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Technical allocation fixture</title><link rel="stylesheet" href="/css/control-v3.css"><link rel="stylesheet" href="/css/bank-workbench.css"><style>body{background:#effaf4;padding:20px;font:14px Arial;color:#073a35}main{max-width:1050px;margin:auto}</style><main><p>Technical Testing fixture — synthetic transport, no finance submission</p>'+partial+'</main><script>'+fixture_js+'</script><script type="module">import {mountBankDocuments} from "/js/bank-multiple-allocation.js";mountBankDocuments(document.querySelector("main"));</script>'
(OUT/'harness.html').write_text(Handler.html,encoding='utf-8');threading.Thread(target=server.serve_forever,daemon=True).start()
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf-8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'];exec(compile(ast.Module(body=nodes,type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-bank-capacity-'));browser=cdp=None;failure=None
try:
    chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try:debug=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
    def wait(expr,seconds=10):
        deadline=time.monotonic()+seconds
        while time.monotonic()<deadline:
            try:
                if cdp.js(expr):return
            except RuntimeError:pass
            time.sleep(.05)
        raise RuntimeError('Browser readiness: '+expr)
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{port}/harness'})
    wait('!!document.querySelector("[data-ma-check]") && !document.querySelector("[data-ma-loading]").hidden===false')
    check('healthy_preparation_survives_more_than_sixty_simulated_seconds',cdp.js('fixture.calls.length===36 && !document.querySelector("[data-ma-retry]").hidden===false'))
    cdp.js('document.querySelector("[data-ma-check]").click();true')
    check('loaded_document_can_be_selected_without_auto_submission',cdp.js('document.querySelector("[data-ma-total]").textContent.includes("200.000") && !document.querySelector("[data-ma-save]").disabled && !fixture.submissions'))
    cdp.js('fixture.mode="timeout";document.querySelector("[data-ma-add]").click();true');wait('!document.querySelector("[data-ma-retry]").hidden')
    check('request_timeout_preserves_selected_allocation',cdp.js('document.querySelector("[data-ma-total]").textContent.includes("200.000") && document.querySelector("[data-ma-error]").textContent.includes("pilihan alokasi tetap tersimpan") && document.querySelector("[data-ma-save]").disabled'))
    cdp.js('document.querySelector("[data-ma-close]").click();fixture.mode="normal";fixture.hidden=true;window.hiddenCalls=fixture.calls.length;document.querySelector("[data-ma-retry]").click();true');time.sleep(.15)
    check('hidden_tab_sends_no_polling_requests',cdp.js('fixture.calls.length===hiddenCalls'))
    cdp.js('fixture.hidden=false;document.dispatchEvent(new Event("visibilitychange"));true');wait('!document.querySelector("[data-ma-save]").disabled')
    check('visible_tab_resumes_and_retains_selection',cdp.js('fixture.calls.length>hiddenCalls && document.querySelector("[data-ma-total]").textContent.includes("200.000")'))
    cdp.js('fixture.mode="limit";document.querySelector("[data-ma-retry]").click();true');wait('document.querySelector("[data-ma-error]").textContent.includes("Persiapan bukti belum selesai")')
    check('overall_preparation_deadline_is_finite',cdp.js('document.querySelector("[data-ma-save]").disabled && document.querySelector("[data-ma-total]").textContent.includes("200.000")'))
    cdp.js('fixture.mode="normal";fixture.revision="changed-source";document.querySelector("[data-ma-retry]").click();true');wait('document.querySelector("[data-ma-error]").textContent.includes("Sumber berubah")')
    check('source_revision_change_rejects_response',cdp.js('document.querySelector("[data-ma-save]").disabled'))
    cdp.js('fixture.revision="fixture-v1";document.querySelector("[data-ma-add]").click();document.querySelector("[data-ma-query]").value="PRIVATE_SEARCH";document.querySelector("[data-ma-search]").click();true');wait('fixture.calls.some(c=>c.method==="POST") && !document.querySelector("[data-ma-save]").disabled')
    check('private_search_remains_body_only',cdp.js('fixture.calls.filter(c=>c.method==="POST").every(c=>!c.url.includes("PRIVATE_SEARCH") && c.body.includes("PRIVATE_SEARCH") && c.body.includes("_source_revision"))'))
    cdp.js('document.querySelector("[data-ma-close]").click();true')
    for name,width,height in [('desktop',1672,941),('mobile',390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.2)
        (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name+'.png')
        check(name+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
    check('no_financial_submission',cdp.js('!fixture.submissions'))
    check('no_javascript_exceptions',not ERRORS)
except Exception as e:
    failure=type(e).__name__+': '+str(e)
finally:
    if cdp:
        try:cdp.call('Browser.close')
        except Exception:pass
    if browser:
        try:browser.wait(timeout=10)
        except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
    server.shutdown();server.server_close()
    result.update(failure=failure,processes_stopped=browser is None or browser.poll() is not None)
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure}),flush=True)
    if failure:raise SystemExit(1)
