"""Normal login and explicit manual draft in an owned synthetic Testing company only."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/bank-switch-performance/2026-11-19/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
PRIVATE=APP/'storage/app/private/runtime'/('qa-manual-'+secrets.token_hex(6)+'.json')
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    wrapped=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}"
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=wrapped,text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
    if p.returncode:raise RuntimeError(p.stderr[-180:])
    return json.loads(p.stdout)
REQUESTS=[];ERRORS=[]
fixture=None;server=browser=cdp=log=None;result={'scope':'Synthetic Testing bank switching only; normal login; no financial POST or provider calls','checks':[],'screenshots':[],'requests':[]};failure=None
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1',8890))==0:raise RuntimeError('Owned port busy; existing process retained')
    fixture=php("$qa=require '../scripts/qa-v2-manual-review.php';$f=$qa->seed("+json.dumps(PASSWORD)+");$f['transaction_ids']=App\\Models\\BankTransaction::where('bank_account_id',$f['account_ids'][0])->orderBy('transaction_date')->pluck('id')->all();echo json_encode($f);")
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

    def check(name,passed):result['checks'].append({'name':name,'passed':bool(passed)})
    a,b=fixture['transaction_ids'][:2]
    def links():return 'Array.from(document.querySelectorAll("[data-bank-transactions] a[data-premium-nav],.v2-transaction-list a[data-premium-nav]"))'
    def click_tx(tx):cdp.js('('+links()+').find(a=>new URL(a.href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)+').click();true')
    def selected(tx):
        return '(new URL(location.href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)+' && !document.querySelector(".premium-shell-loading") && !!document.querySelector("#premium-shell[data-ready=true]"))'
    result['latency']=[]
    for legacy in [True,False]:
        params={'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][0],'snapshot_id':fixture['snapshot_id'],'cutoff':'2026-11-02','bank_transaction_id':a}
        if legacy:params['legacy']=1
        nav('/workspace/bank?'+urllib.parse.urlencode(params))
        wait('!!document.querySelector('+json.dumps('[data-bank-transactions]' if legacy else '.v2-transaction-list')+')')
        stage='manual' if legacy else 'smart'
        for width,height in [(1440,1000),(390,844)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
            cdp.js("window.__switchTimings=[];window.__realFetch=window.__realFetch||window.fetch;window.fetch=async function(...args){const start=performance.now();const r=await window.__realFetch.apply(this,args);if(new URL(args[0],location.href).pathname==='/workspace/bank')window.__switchTimings.push(performance.now()-start);return r;};true")
            samples=[]
            for tx in [b,a,b,a]:
                start=time.monotonic();click_tx(tx);wait(selected(tx));samples.append(round(time.monotonic()-start,3))
                check(stage+'_'+str(width)+'_selected_'+str(len(samples)),cdp.js('!!document.querySelector('+json.dumps('[data-bank-transactions] tr[aria-selected=true] a' if legacy else '.v2-transaction-list a[aria-current=true]')+') && new URL(document.querySelector('+json.dumps('[data-bank-transactions] tr[aria-selected=true] a' if legacy else '.v2-transaction-list a[aria-current=true]')+').href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)))
            result['latency'].append({'view':stage,'width':width,'click_to_settled_seconds':samples,'http_ms':cdp.js('window.__switchTimings')})
            # First response is delayed deterministically; the second click must win without displaying the first choice.
            cdp.js("window.__delayOnce=true;window.__observed=[];window.fetch=async function(...args){const r=await window.__realFetch.apply(this,args);if(window.__delayOnce){window.__delayOnce=false;await new Promise(resolve=>setTimeout(resolve,450));}return r;};window.__observer?.disconnect();window.__observer=new MutationObserver(()=>{const e=document.querySelector('[data-bank-transactions] tr[aria-selected=true] a,.v2-transaction-list a[aria-current=true]');if(e)window.__observed.push(new URL(e.href).searchParams.get('bank_transaction_id'));});window.__observer.observe(document.body,{childList:true,subtree:true});true")
            click_tx(b);check(stage+'_'+str(width)+'_bank_links_reachable_while_loading',cdp.js('getComputedStyle(('+links()+').find(a=>new URL(a.href).searchParams.get("bank_transaction_id")==='+json.dumps(a)+')).pointerEvents==="auto"'));click_tx(a);wait('!document.querySelector(".premium-shell-loading")');wait(selected(a))
            check(stage+'_'+str(width)+'_latest_click_wins',cdp.js('!window.__observed.includes('+json.dumps(b)+')'))
            cdp.js('window.__observer.disconnect();window.fetch=window.__realFetch;true')
            # Offline failure retains the previous selection; retry must actually fetch the intended transaction.
            cdp.call('Network.emulateNetworkConditions',{'offline':True,'latency':0,'downloadThroughput':0,'uploadThroughput':0})
            click_tx(b);wait('!!document.querySelector("[data-request-status].error")')
            check(stage+'_'+str(width)+'_offline_keeps_previous',cdp.js('new URL(location.href).searchParams.get("bank_transaction_id")==='+json.dumps(a)))
            cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
            cdp.js('document.querySelector("[data-retry-preview]").click();true');wait(selected(b))
            check(stage+'_'+str(width)+'_retry_fetches_intended',True)
            cdp.js("document.querySelector('[data-bank-transactions],.v2-transaction-list').scrollIntoView({block:'start'});true");time.sleep(.25)
            state=cdp.js('({overflow:document.documentElement.scrollWidth>innerWidth,uncompiled:/@include\\(|@if\\(/.test(document.body.innerText)})')
            name=f'{stage}-switch-{width}.png';(OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append({'file':name,**state});check(stage+'_'+str(width)+'_responsive',not state['overflow'] and not state['uncompiled'])
            click_tx(a);wait(selected(a))
        # Native back returns the preceding selected transaction through the existing popstate flow.
        click_tx(b);wait(selected(b));cdp.js('history.back();true');wait(selected(a));check(stage+'_history_back',True)
    check('no_runtime_js_errors',not errors)
    check('only_normal_login_and_context_posts',all(r['method'] in ['GET','HEAD'] or r['path'] in ['/login','/context/source'] for r in result['requests']))
    proof=php("echo json_encode(['cases'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',"+str(fixture['source_ids'][0])+")->count(),'allocations'=>App\\Models\\BankAllocation::where('sap_data_source_id',"+str(fixture['source_ids'][0])+")->count()]);")
    result['proof']=proof;check('no_financial_mutation',proof=={'cases':0,'allocations':0})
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
