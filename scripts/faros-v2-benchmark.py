"""Owned synthetic Testing workload, ten independent users/processes, and browser evidence."""
import sys, ast, base64, concurrent.futures, http.cookiejar, json, os, re, secrets, shutil, socket, subprocess, tempfile, threading, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/faros-v2/evidence/phase-b/benchmark'
if '--output' in sys.argv:
    OUT=Path(sys.argv[sys.argv.index('--output')+1]).resolve()
    if not OUT.is_relative_to(ROOT/'docs/faros-v2/evidence'):
        raise SystemExit('Benchmark output must remain in FAROS V2 evidence')
OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php')
FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0)
PRIVATE=APP/'storage/app/private/runtime'
PRIVATE.mkdir(parents=True,exist_ok=True)
TAG=secrets.token_hex(6)
RECOVERY=PRIVATE/('qa-v2-'+TAG+'.json')
PASSWORD=secrets.token_hex(22)+'Qa1!'
REQUESTS=[]
ERRORS=[]
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"

def code_for(code):
    return BOOT+"try {"+code+"} catch(Throwable $error){fwrite(STDERR,get_class($error).' at '.basename($error->getFile()).':'.$error->getLine());exit(1);}"

def php(code,timeout=900):
    run=subprocess.run([PHP,'-d','memory_limit=512M'],input=code_for(code),cwd=APP,text=True,capture_output=True,creationflags=FLAGS,timeout=timeout)
    if run.returncode:
        # Only class/file/line from the wrapper is persisted; no SQL/configuration/error payloads.
        raise RuntimeError('Owned PHP check failed: '+run.stderr[-180:])
    return json.loads(run.stdout) if run.stdout.strip() else None

def fixture_code(f):
    return "$fixture=json_decode("+json.dumps(json.dumps(f,separators=(',',':')))+",true);$qa=require '../scripts/qa-v2-workload.php';"

def port_free(port):
    with socket.socket() as probe:return probe.connect_ex(('127.0.0.1',port))!=0

def login(port,email):
    opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    base=f'http://127.0.0.1:{port}'
    html=opener.open(base+'/login',timeout=120).read().decode()
    token=re.search(r'name="_token" value="([^"]+)"',html)[1]
    html=opener.open(base+'/login',urllib.parse.urlencode({'_token':token,'email':email,'password':PASSWORD}).encode(),timeout=120).read().decode()
    token=re.search(r'<meta name="csrf-token" content="([^"]+)"',html)[1]
    opener.open(base+'/context/source',urllib.parse.urlencode({'_token':token,'source_choice':'faros:Testing'}).encode(),timeout=120).read()
    return opener

def percentile(values,p):
    values=sorted(values);return round(values[min(len(values)-1,max(0,int((len(values)-1)*p)))],3) if values else None

fixture=None;servers=[];logs=[];browser=cdp=None;matcher=None;profile=None
result={'scope':'Synthetic Testing only; no live SAP calls','requested':{'transactions':15000,'companies':13,'accounts':60,'independent_users':10},'checks':[],'samples':[],'screenshots':[]}
failure=None
try:
    if any(not port_free(p) for p in range(8890,8900)):raise RuntimeError('Owned QA port occupied; existing server retained')
    print('Seeding isolated 15k / 13 companies / 60 accounts workload...',flush=True)
    if '--reuse' in sys.argv:
        fixture=json.loads(Path(sys.argv[sys.argv.index('--reuse')+1]).read_text(encoding='utf8'))
        php(fixture_code(fixture)+"echo json_encode($qa->reactivate($fixture,"+json.dumps(PASSWORD)+"));")
    else:
        fixture=php("$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+","+json.dumps(str(RECOVERY).replace('\\','/'))+"));")
    RECOVERY.write_text(json.dumps(fixture),encoding='utf8')
    result['seed_seconds']=fixture['seed_seconds']
    result['fixture_state']='Reused Testing dataset with existing provisional recommendations; rerun throughput' if '--reuse' in sys.argv else 'Fresh synthetic dataset'
    env=os.environ.copy();env.update({'APP_ENV':'testing','FAROS_V2_MATCHING':'true','FAROS_V2_COMMAND_CENTER':'true','FAROS_V2_BATCH_ACTIONS':'true','FAROS_SAP_LOCAL_CURRENCIES_JSON':json.dumps(fixture['currencies'])})
    for port in range(8890,8900):
        log=open(OUT/f'server-{port}.log','w',encoding='utf8');logs.append(log)
        servers.append(subprocess.Popen([PHP,'-d','memory_limit=512M','-d','opcache.enable_cli='+('1' if '--opcache' in sys.argv else '0'),'-S',f'127.0.0.1:{port}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS))
    for port in range(8890,8900):
        for _ in range(100):
            try:urllib.request.urlopen(f'http://127.0.0.1:{port}/login',timeout=2).close();break
            except Exception:time.sleep(.1)
        else:raise RuntimeError('Owned server unavailable')
    openers=[login(8890+i,user['email']) for i,user in enumerate(fixture['users'])]
    result['http_runtime']={'independent_php_processes':10,'opcache_enable_cli':'--opcache' in sys.argv,'memory_limit_per_process':'512M','actual_shared_user_server_reused':False}
    if '--matching-evidence' in sys.argv:
        artifact=Path(sys.argv[sys.argv.index('--matching-evidence')+1]);result['matching']=json.loads(artifact.read_text(encoding='utf8'))['matching'];result['matching_provenance']=artifact.name
    result['warmup']=[]
    for name,path in [('center','/dashboard?mode=operational&period_start=2026-10-01&period_end=2026-10-31'),('matching','/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][0],'period_start':'2026-10-01','cutoff':'2026-10-31'}))]:
        started=time.perf_counter();reply=openers[0].open('http://127.0.0.1:8890'+path,timeout=180);reply.read();result['warmup'].append({'endpoint':name,'seconds':round(time.perf_counter()-started,3),'status':reply.status})
    # Establish simultaneous arrivals across ten distinct authenticated sessions and PHP processes.
    barrier=threading.Barrier(10)
    def user_load(i,phase):
        account=fixture['account_ids'][i%60]
        paths=[('center','/dashboard?mode=operational&period_start=2026-10-01&period_end=2026-10-31'),('matching','/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':account,'period_start':'2026-10-01','cutoff':'2026-10-31'})),('task_filter','/workspace/bank?mode=operational&tab=Command+Center&period_start=2026-10-01&period_end=2026-10-31&priority=High')]
        samples=[];barrier.wait(timeout=30)
        for round_index in range(2):
            for name,path in paths:
                started=time.perf_counter();response=openers[i].open(f'http://127.0.0.1:{8890+i}'+path,timeout=180);body=response.read();elapsed=time.perf_counter()-started
                if response.status!=200 or b'data-v2-reconciliation' not in body or b'@include(' in body or b'@php' in body:raise RuntimeError('Workload page failed or uncompiled template')
                samples.append({'phase':phase,'user':i+1,'endpoint':name,'seconds':round(elapsed,3),'bytes':len(body),'status':response.status})
        return samples
    for phase in (['after_matching'] if '--http-only' in sys.argv else ['before_matching','after_matching']):
        if phase=='after_matching' and '--http-only' not in sys.argv:
            print('Executing 60 authenticated matching runs (15k transactions)...',flush=True)
            result['matching']=php(fixture_code(fixture)+"echo json_encode($qa->match($fixture,"+json.dumps(str(OUT/'matching-progress.json').replace('\\','/'))+"));",timeout=1800)
            result['checks'].append({'name':'all_15000_results','passed':result['matching']['results']==15000 and all(r['status']=='completed' and r['processed']==250 for r in result['matching']['runs'])})
            result['checks'].append({'name':'provisional_does_not_publish_cash','passed':result['matching']['final_allocations']==0})
            result['checks'].append({'name':'all_runs_use_final_engine_2_3','passed':all(r.get('engine_version')=='bank-v2.3' for r in result['matching']['runs'])})
            # Record cold rebuild separately, then compare warm HTTP samples consistently across phases.
            for name,path in [('center','/dashboard?mode=operational&period_start=2026-10-01&period_end=2026-10-31'),('matching','/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][0],'period_start':'2026-10-01','cutoff':'2026-10-31'}))]:
                started=time.perf_counter();reply=openers[0].open('http://127.0.0.1:8890'+path,timeout=180);reply.read();result['warmup'].append({'phase':'after_matching','endpoint':name,'seconds':round(time.perf_counter()-started,3),'status':reply.status})
        print('Measuring '+phase+' with 10 independent users...',flush=True)
        with concurrent.futures.ThreadPoolExecutor(max_workers=10) as pool:
            for samples in pool.map(lambda i:user_load(i,phase),range(10)):result['samples'].extend(samples)
    print('Testing ten-process proposal ownership collision...',flush=True)
    result_id=php(fixture_code(fixture)+"echo json_encode(App\\Models\\BankMatchResult::whereIn('bank_matching_run_id',App\\Models\\BankMatchingRun::select('id')->whereIn('bank_account_id',$fixture['account_ids']))->where('reason_code','UNIQUE_EXACT_PROVISIONAL')->whereIn('bank_transaction_id',App\\Models\\BankMatchCurrent::select('bank_transaction_id')->whereNull('reconciliation_case_id'))->value('id'));")
    def collide(i):
        request_key=secrets.token_hex(4)+'-'+secrets.token_hex(2)+'-4'+secrets.token_hex(2)[1:]+'-a'+secrets.token_hex(2)[1:]+'-'+secrets.token_hex(6)
        code=fixture_code(fixture)+"config(['v2.matching'=>true,'v2.command_center'=>true,'sap.local_currencies'=>$fixture['currencies']]);try{$case=app(App\\Services\\Reconciliation\\SmartBankMatching::class)->accept(App\\Models\\User::findOrFail("+str(fixture['users'][i]['id'])+"),["+json.dumps(result_id)+"],"+json.dumps(request_key)+");echo json_encode(['accepted'=>true,'case_id'=>$case->id]);}catch(DomainException $e){echo json_encode(['accepted'=>false,'reason_code'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REFUSED']);}"
        return php(code,timeout=180)
    with concurrent.futures.ThreadPoolExecutor(max_workers=10) as pool:result['collision']=list(pool.map(collide,range(10)))
    result['checks'].append({'name':'one_proposal_owner_from_ten_processes','passed':sum(r['accepted'] for r in result['collision'])==1})
    # Separate fresh Chrome profile: never attach to user sessions or read their cookies.
    print('Capturing real rendered desktop/mobile UI...',flush=True)
    source=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
    definitions=[n for n in source.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
    exec(compile(ast.unparse(ast.Module(body=definitions,type_ignores=[])),'<existing-qa-cdp>','exec'),globals())
    chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    profile=Path(tempfile.mkdtemp(prefix='faros-v2-owned-chrome-'))
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
    cdp.call('Emulation.setEmulatedMedia',{'features':[{'name':'prefers-reduced-motion','value':'reduce'}]})
    def wait(expression,timeout=90):
        start=time.monotonic()
        while time.monotonic()-start<timeout:
            try:
                if cdp.js(expression):return
            except RuntimeError:pass
            time.sleep(.1)
        raise RuntimeError('Owned browser readiness timeout')
    def navigate(path):
        cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890'+path});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
    cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890/login'});wait('!!document.querySelector("#email")')
    cdp.js("document.querySelector('#email').value="+json.dumps(fixture['users'][0]['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
    wait('location.pathname==="/dashboard" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
    cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'faros:Testing'})}).then(r=>r.ok)")
    pages_to_capture=[('dashboard','/dashboard?mode=operational&period_start=2026-10-01&period_end=2026-10-31'),('matching','/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][1],'period_start':'2026-10-01','cutoff':'2026-10-31'}))]
    for width,height in [(1672,941),(1440,900),(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
        for name,path in pages_to_capture:
            navigate(path);cdp.js('document.fonts.ready.then(()=>new Promise(r=>setTimeout(r,200))).then(()=>true)')
            state=cdp.js('({overflow:document.documentElement.scrollWidth>innerWidth,title:document.querySelector("h1")?.innerText,uncompiled:/@include\\(|@php/.test(document.body.innerText)})')
            cdp.call('Page.captureScreenshot',{'format':'png'})
            raw=cdp.call('Page.captureScreenshot',{'format':'png'})
            name=f'{name}-{width}.png';(OUT/name).write_bytes(base64.b64decode(raw['data']));result['screenshots'].append({'file':name,**state})
            result['checks'].append({'name':'no_body_overflow_'+name,'passed':not state['overflow'] and not state['uncompiled']})
    if '--include-sap' in sys.argv:
        for width,height in [(1440,900),(390,844)]:
            cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
            cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890/workspace/sap?tab=Sync%20Periode&source_id='+str(fixture['source_ids'][0])})
            wait("document.querySelectorAll('.sap-object-options input').length===7")
            options=cdp.js("Array.from(document.querySelectorAll('.sap-object-options input')).map(e=>({value:e.value,checked:e.checked}))")
            state=cdp.js("({overflow:document.documentElement.scrollWidth>innerWidth,uncompiled:/@checked|@include\\(/.test(document.body.innerText)})")
            name=f'sap-sync-{width}.png';raw=cdp.call('Page.captureScreenshot',{'format':'png'});(OUT/name).write_bytes(base64.b64decode(raw['data']));result['screenshots'].append({'file':name,**state})
            result['checks'].append({'name':'sap_optional_evidence_'+str(width),'passed':len(options)==7 and sum(o['checked'] for o in options)==5 and all(not o['checked'] for o in options if o['value'] in ['Down Payments','Deposits']) and not state['overflow'] and not state['uncompiled']})
        result['sap_scope_options']=options
    navigate(pages_to_capture[0][1]);cdp.js("document.querySelector('[data-v2-chart-toggle=table]').click();true")
    result['checks'].append({'name':'chart_table_toggle','passed':cdp.js("!document.querySelector('[data-v2-chart-table]').hidden && document.querySelector('[data-v2-chart]').hidden")})
    errors=ERRORS
    result['checks'].append({'name':'no_browser_runtime_errors','passed':not errors});result['browser_error_count']=len(errors)
    result['audit_valid_before_retirement']=php("echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());",timeout=180)
    result['checks'].append({'name':'audit_chain_valid','passed':result['audit_valid_before_retirement']})
except Exception as error:
    failure=type(error).__name__+': '+str(error)
finally:
    if cdp:
        try:cdp.call('Browser.close')
        except Exception:pass
    if browser:
        try:browser.wait(timeout=10)
        except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
    for server in servers:
        server.terminate();server.wait(timeout=15)
    for log in logs:log.close()
    if fixture is None and RECOVERY.exists():fixture=json.loads(RECOVERY.read_text())
    if fixture:
        try:result['qa_retired']=php(fixture_code(fixture)+"echo json_encode($qa->retire($fixture));",timeout=180)
        except Exception as error:result['qa_retired']=False;result['retirement_error']=type(error).__name__+': '+str(error)
    result['latency']=[]
    for phase in ['before_matching','after_matching']:
        for endpoint in ['center','matching','task_filter']:
            values=[s['seconds'] for s in result['samples'] if s['phase']==phase and s['endpoint']==endpoint]
            result['latency'].append({'phase':phase,'endpoint':endpoint,'requests':len(values),'p50_seconds':percentile(values,.5),'p95_seconds':percentile(values,.95),'max_seconds':max(values) if values else None})
    result['failure']=failure;result['processes_stopped']=all(s.poll() is not None for s in servers) and (browser is None or browser.poll() is not None)
    (OUT/'results.json').write_text(json.dumps(result,indent=2,ensure_ascii=False)+'\n',encoding='utf8')
    print(json.dumps({'failure':failure,'checks_passed':sum(c['passed'] for c in result['checks']),'checks_failed':sum(not c['passed'] for c in result['checks']),'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}),flush=True)
    if failure or any(not c['passed'] for c in result['checks']) or not result.get('qa_retired'):raise SystemExit(1)
