"""Isolated Testing UI: automatic name matching and context refresh; no financial approval.
No SAP calls, real user credentials, automatic approval or local finance changes.
"""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/evidence/bank-gl-latency/2026-12-12/browser'
OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php'); FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0); PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+code,text=True,cwd=APP,capture_output=True,timeout=180,creationflags=FLAGS)
    if p.returncode: raise RuntimeError('Guarded QA command failed')
    try: return json.loads(p.stdout)
    except json.JSONDecodeError:
        import re
        safe=re.findall(r'(?:DomainException|RuntimeException|[A-Za-z]+Exception|[A-Z_]{8,}|[A-Za-z][A-Za-z0-9_]+\.php(?::[0-9]+)?)',p.stdout)
        raise RuntimeError('QA command returned non-JSON; safe diagnostics: '+','.join(safe[:16]))
result={'scope':'Synthetic Testing UI only: pending/GET refresh, errors/retry, stale response, no financial mutation. No Production browser HTTP claim.','checks':[],'screenshots':[]}
fixture=server=browser=cdp=log=None; errors=[]; failure=None; REQUESTS=[]; ERRORS=[]; REQUEST_METHODS=[]
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)})
    print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value: raise RuntimeError(name)
try:
    fixture=php("$qa=require '../scripts/qa-bank-gl-latency.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+",'bank')); ")
    (OUT/'fixture-ids.json').write_text(json.dumps(fixture,indent=2),encoding='utf8')
    def finance():
        return php('$id='+str(fixture['company_id'])+";echo json_encode(['cases'=>Illuminate\\Support\\Facades\\DB::table('reconciliation_cases')->where('company_id',$id)->count(),'allocations'=>Illuminate\\Support\\Facades\\DB::table('bank_allocations')->whereIn('bank_transaction_id',App\\Models\\BankTransaction::where('company_id',$id)->select('id'))->count()]);")
    baseline=finance()
    with socket.socket() as probe: probe.bind(('127.0.0.1',0)); port=probe.getsockname()[1]
    env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_V2_MATCHING='true',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_BANK_ASYNC_DISPLAY='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps({str(fixture['source_id']):'IDR'}))
    log=(OUT/'server.log').open('w',encoding='utf8')
    server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S',f'127.0.0.1:{port}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
    for _ in range(100):
        try: urllib.request.urlopen(f'http://127.0.0.1:{port}/login',timeout=2).close();break
        except Exception: time.sleep(.1)
    tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'];cdp_source=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace("REQUESTS.append(message['params']['request']['url'])", "REQUESTS.append(message['params']['request']['url']); REQUEST_METHODS.append({k:message['params']['request'].get(k) for k in ['method','url']})");exec(compile(cdp_source,'<owned-cdp>','exec'),globals())
    profile=Path(tempfile.mkdtemp(prefix='faros-bank-reader-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try: debug=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError): time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));cdp.socket.settimeout(60)
    cdp.on_event=lambda method,p: errors.append('runtime_exception') if method=='Runtime.exceptionThrown' else None
    for method in ['Page.enable','Runtime.enable','Network.enable']: cdp.call(method)
    def wait(expr,timeout=60):
        deadline=time.monotonic()+timeout
        while time.monotonic()<deadline:
            try:
                if cdp.js(expr): return
            except RuntimeError: pass
            time.sleep(.1)
        raise RuntimeError('Browser readiness timeout')
    def nav(path):
        origin=cdp.js('performance.timeOrigin');cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{port}'+path});wait('performance.timeOrigin!=='+repr(origin)+' && document.readyState==="complete"')
    def capture(name,width,height,selector=None):
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
        cdp.js('document.querySelector('+json.dumps(selector)+').scrollIntoView({block:"start"});true' if selector else 'scrollTo(0,0);true');time.sleep(.2)
        (OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name)
        check(name+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    nav('/login');wait('!!document.querySelector("#email")');cdp.js("document.querySelector('#email').value="+json.dumps(fixture['actors']['maker']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true");wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
    cdp.js("(()=>{const f=document.createElement('form');f.method='post';f.action='/context/source';for(const [k,v] of Object.entries({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:"+json.dumps('sap:'+str(fixture['source_id']))+"})){const i=document.createElement('input');i.name=k;i.value=v;f.append(i)}document.body.append(f);f.requestSubmit();return true})()")
    wait('document.readyState==="complete" && !!document.querySelector("[data-global-source]")')
    url='/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Bank-to-GL','account_id':fixture['account_id'],'snapshot_id':fixture['sap_snapshot_id'],'cutoff':'2026-11-02'})
    nav(url);wait('!!document.querySelector("[data-bank-gl-pending]")')
    check('cold_tab_has_nonblocking_pending_state',cdp.js('!!document.querySelector("[data-gl-preparation] progress") && !document.querySelector("#premium-shell[aria-busy=true]")'))
    check('pending_is_not_mislabeled_missing_statement',cdp.js('!document.querySelector("[data-bank-gl-analysis]").textContent.includes("Belum ada rekening koran approved yang seluruh periodenya")'))
    capture('pending-desktop.png',1672,941,'[data-bank-gl-analysis]')
    ids={k:fixture[k] for k in ['account_id','sap_snapshot_id']};ids['actor_id']=fixture['actors']['maker']['id']
    warm="$f=json_decode("+json.dumps(json.dumps(ids))+",true);config(['sap.local_currencies."+str(fixture['source_id'])+"'=>'IDR']);(new App\\Jobs\\WarmBankWorkspaceProjection($f['actor_id'],$f['account_id'],$f['sap_snapshot_id'],'2026-11-02'))->handle();echo json_encode(['ready'=>true]);"
    check('authorized_worker_preparation_completes',php(warm)['ready'])
    wait('!!document.querySelector("[data-gl-metric]") && !document.querySelector("[data-bank-gl-pending]")')
    check('GET_polling_displays_ready_result_without_reload',cdp.js('location.search.includes("Bank-to-GL") && document.querySelector("[data-gl-metric=gl_closing]").textContent.includes("900.000")'))
    check('company_overview_rendered',cdp.js('!!document.querySelector("[data-bank-balance-overview]")'))
    capture('ready-desktop.png',1672,941,'[data-bank-gl-analysis]');capture('ready-mobile.png',390,844,'[data-bank-gl-analysis]')
    check('no_financial_actions_sent',not any(r['method']=='POST' and any(x in r['url'] for x in ['/bank/','/statements/']) for r in REQUEST_METHODS))
    check('financial_finalization_preserved',finance()==baseline)
    # A different cutoff has its own cold projection. Simulate a network failure only for display GETs.
    nav(url.replace('2026-11-02','2026-11-03'));wait('!!document.querySelector("[data-bank-gl-pending]")')
    cdp.js("window.__glFetch=window.fetch;window.fetch=(url,options)=>String(url).includes('/workspace/bank')?Promise.reject(new Error('offline')):window.__glFetch(url,options);true")
    wait('document.querySelector("[data-gl-preparation-retry]")?.hidden===false')
    check('network_failure_stops_loader_and_exposes_retry',cdp.js('document.querySelector("[data-gl-preparation] progress").hidden && document.querySelector("[data-gl-preparation] .premium-spinner").hidden'))
    cdp.js('window.fetch=(url,options)=>{window.__glPendingCalls=(window.__glPendingCalls||0)+1;return new Promise(resolve=>window.__glResolve=resolve)};document.querySelector("[data-gl-preparation-retry]").click();document.querySelector("[data-gl-preparation-retry]").click();true')
    wait('!!window.__glResolve')
    check('retry_prevents_duplicate_GET_submission',cdp.js('window.__glPendingCalls===1'))
    cdp.js('window.__glRevision=document.querySelector("[data-global-source]").dataset.sourceRevision;document.querySelector("[data-global-source]").dataset.sourceRevision="changed-source-test";window.__glResolve(new Response("STALE_TEST_SENTINEL",{status:200}));true')
    time.sleep(.4)
    check('source_change_discards_old_inflight_response',cdp.js('!document.body.textContent.includes("STALE_TEST_SENTINEL") && !!document.querySelector("[data-bank-gl-pending]")'))
    cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision=window.__glRevision;window.fetch=window.__glFetch;true')
    check('no_runtime_javascript_errors',not errors and not ERRORS)
    cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true");wait('location.pathname==="/login"')
except Exception as error:
    failure=type(error).__name__+': '+str(error)
    if cdp:
        try: (OUT/'failure.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
        except Exception: pass
finally:
    if cdp:
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate();browser.wait(timeout=10)
    if server: server.terminate();server.wait(timeout=10)
    if log: log.close()
    if fixture:
        try:
            cleanup="$account="+str(fixture['account_id'])+";$actor="+str(fixture['actors']['maker']['id'])+";$deleted=0;foreach(Illuminate\\Support\\Facades\\DB::table('jobs')->whereNull('reserved_at')->get(['id','payload']) as $job){$p=json_decode($job->payload,true);if(($p['data']['commandName']??'')!==App\\Jobs\\WarmBankWorkspaceProjection::class)continue;$j=unserialize($p['data']['command'],['allowed_classes'=>[App\\Jobs\\WarmBankWorkspaceProjection::class]]);if($j->accountId===$account&&$j->actorId===$actor)$deleted+=Illuminate\\Support\\Facades\\DB::table('jobs')->where('id',$job->id)->whereNull('reserved_at')->delete();}echo json_encode(['own_unreserved_display_jobs_removed'=>$deleted]);"
            result['job_cleanup']=php(cleanup)
        except Exception: result['job_cleanup']=False
        f={'company_ids':[fixture['company_id']],'account_ids':[fixture['account_id']],'source_ids':[fixture['source_id']],'actor_ids':[v['id'] for v in fixture['actors'].values()],'admin_id':fixture['actors']['admin']['id']}
        try: result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(f)) +",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception: result['qa_retired']=False
    result.update(failure=failure,javascript_errors=errors+ERRORS,processes_stopped=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None))
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure,'retired':result.get('qa_retired')}),flush=True)
    if failure or not result.get('qa_retired'): raise SystemExit(1)
