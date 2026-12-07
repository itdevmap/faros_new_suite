"""Normal login and explicit manual draft in an owned synthetic Testing company only."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app';OUT=ROOT/'docs/faros-v2/evidence/vpn-continuation/manual-browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
PRIVATE=APP/'storage/app/private/runtime'/('qa-manual-'+secrets.token_hex(6)+'.json')
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    wrapped=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}"
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=wrapped,text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
    if p.returncode:raise RuntimeError(p.stderr[-180:])
    return json.loads(p.stdout)
REQUESTS=[];ERRORS=[]
fixture=None;server=browser=cdp=log=None;result={'scope':'Synthetic Testing only; normal browser login; no actual SMA financial action or provider calls','checks':[],'screenshots':[],'requests':[]};failure=None
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1',8890))==0:raise RuntimeError('Owned port busy; existing process retained')
    fixture=php("$qa=require '../scripts/qa-v2-manual-review.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
    PRIVATE.write_text(json.dumps(fixture),encoding='utf8')
    env=os.environ.copy();env.update(APP_ENV='testing',FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
    log=(OUT/'server.log').open('w',encoding='utf8')
    server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:8890','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
    for _ in range(100):
        try:urllib.request.urlopen('http://127.0.0.1:8890/login',timeout=2).close();break
        except Exception:time.sleep(.1)
    source=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
    nodes=[n for n in source.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
    cdp_source=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self, 'on_event'):\n                self.on_event(message['method'], message.get('params', {}))")
    exec(compile(cdp_source,'<existing-owned-cdp>','exec'),globals())
    profile=Path(tempfile.mkdtemp(prefix='faros-manual-owned-chrome-'))
    chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    errors=[]
    def event(method,params):
        if method=='Runtime.exceptionThrown':errors.append('runtime_exception')
        if method=='Network.requestWillBeSent':
            req=params['request'];result['requests'].append({'method':req['method'],'path':urllib.parse.urlparse(req['url']).path})
    cdp.on_event=event
    for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
    cdp.call('Emulation.setEmulatedMedia',{'features':[{'name':'prefers-reduced-motion','value':'reduce'}]})
    def wait(expr,timeout=90):
        start=time.monotonic()
        while time.monotonic()-start<timeout:
            try:
                if cdp.js(expr):return
            except RuntimeError:pass
            time.sleep(.1)
        raise RuntimeError('Owned manual browser readiness timeout')
    def nav(path):
        cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890'+path});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
    cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890/login'});wait('!!document.querySelector("#email")')
    cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
    wait('location.pathname==="/dashboard" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
    cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'faros:Testing'})}).then(r=>r.ok)")
    path='/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][0],'snapshot_id':fixture['snapshot_id'],'cutoff':'2026-11-02','bank_transaction_id':fixture['transaction_id']})
    def capture(stage):
        for width,height in [(1440,1000),(390,844)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});cdp.js('document.fonts.ready.then(()=>true)');time.sleep(.25)
            cdp.js("(()=>{const e="+("document.querySelector('[data-manual-candidate-review]')" if stage=='manual-candidate' else "Array.from(document.querySelectorAll('.control-feedback')).find(e=>e.innerText.startsWith('Referensi belum cocok. Draft ini'))")+";e?.scrollIntoView({block:'center',inline:'nearest'});let p=e;while(p){p.scrollLeft=0;p=p.parentElement;}return true})()")
            cdp.js('new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))).then(()=>true)')
            state=cdp.js("(()=>{const e="+("document.querySelector('[data-manual-candidate-review]')" if stage=='manual-candidate' else "Array.from(document.querySelectorAll('.control-feedback')).find(e=>e.innerText.startsWith('Referensi belum cocok. Draft ini'))")+";const r=e.getBoundingClientRect();return {overflow:document.documentElement.scrollWidth>innerWidth,uncompiled:/@include\\(|@if\\(/.test(document.body.innerText),target_left:r.left,target_right:r.right,sidebar_right:document.querySelector('.v3-sidebar').getBoundingClientRect().right,scroll_x:scrollX}})()");name=f'{stage}-{width}.png';raw=cdp.call('Page.captureScreenshot',{'format':'png'});(OUT/name).write_bytes(base64.b64decode(raw['data']));result['screenshots'].append({'file':name,**state});result['checks'].append({'name':name,'passed':not state['overflow'] and not state['uncompiled'] and state['target_left']>=-1 and state['target_right']<=width+1 and (width>760 or state['sidebar_right']<=1)})
    nav(path);wait('!!document.querySelector("[data-manual-candidate-review]")')
    result['checks'].append({'name':'ack_required_before_submit','passed':cdp.js("!document.querySelector('[data-manual-candidate-review]').checkValidity()")})
    capture('manual-candidate')
    cdp.js("document.querySelector('[data-manual-candidate-review] input[name=evidence_reviewed]').checked=true;document.querySelector('[data-manual-candidate-review] button').click();true")
    wait('new URLSearchParams(location.search).has("case_id") && document.body.innerText.includes("Referensi belum cocok")')
    result['checks'].append({'name':'explicit_manual_draft_warning_visible','passed':cdp.js('document.body.innerText.includes("Referensi belum cocok")')});capture('manual-draft')
    f=json.dumps(json.dumps(fixture,separators=(',',':')))
    proof=php("$f=json_decode("+f+",true);$c=App\\Models\\ReconciliationCase::where('sap_data_source_id',$f['source_ids'][0])->sole();app(App\\Services\\Reconciliation\\ReconciliationWorkflow::class)->integrity($c);echo json_encode(['status'=>$c->status,'origin'=>App\\Models\\BankMatchCurrent::where('bank_transaction_id',$f['transaction_id'])->value('match_origin'),'cases'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',$f['source_ids'][0])->count(),'final_allocations'=>App\\Models\\BankAllocation::where('sap_data_source_id',$f['source_ids'][0])->count(),'manual_audit'=>App\\Models\\AuditEvent::where('entity_id',$c->id)->where('action','matching.manual_review_linked')->count()]);")
    result['proof']=proof;result['checks'].append({'name':'only_one_signed_manual_draft_no_final_allocation','passed':proof=={'status':'draft','origin':'MANUAL','cases':1,'final_allocations':0,'manual_audit':1}})
    result['checks'].append({'name':'no_runtime_js_errors','passed':not errors})
    result['checks'].append({'name':'no_other_financial_posts','passed':any(r['method']=='POST' and r['path']=='/bank/matching-results/'+fixture['result_id']+'/manual' for r in result['requests']) and all(r['method'] in ['GET','HEAD'] or r['path'] in ['/login','/context/source','/bank/matching-results/'+fixture['result_id']+'/manual'] for r in result['requests'])})
except Exception as e:failure=type(e).__name__+': '+str(e)
finally:
    if cdp:
        try:cdp.call('Browser.close')
        except Exception:pass
    if browser:
        try:browser.wait(timeout=10)
        except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
    if server:server.terminate();server.wait(timeout=15)
    if log:log.close()
    if fixture:
        try:result['qa_retired']=php("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception as e:result['qa_retired']=False;result['retirement_failure']=type(e).__name__
    result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None);(OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps({'failure':failure,'checks_passed':sum(c['passed'] for c in result['checks']),'checks_failed':sum(not c['passed'] for c in result['checks']),'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}),flush=True)
    if failure or any(not c['passed'] for c in result['checks']) or not result.get('qa_retired'):raise SystemExit(1)
