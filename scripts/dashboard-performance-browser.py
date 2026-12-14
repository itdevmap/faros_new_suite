"""Isolated Testing UI: candidate metadata typography; no financial approval.
No SAP calls, real user credentials, automatic approval or local finance changes.
"""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/evidence/dashboard-performance/2026-12-13/browser'
OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php'); FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0); PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try {"+code+"} catch (Throwable $e) {echo json_encode(['qa_error_class'=>get_class($e),'qa_error_file'=>basename($e->getFile()),'qa_error_line'=>$e->getLine(),'qa_error_reason'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():null]);exit(1);}",text=True,cwd=APP,capture_output=True,timeout=240,creationflags=FLAGS,env=globals().get("env",os.environ.copy()))
    if p.returncode: raise RuntimeError('Guarded QA command failed: '+p.stdout.strip()[:500])
    return json.loads(p.stdout)
result={'scope':'Synthetic Testing native cold/ready Dashboard financial + monitoring, real isolated database display queue; no SAP or financial approval','checks':[],'screenshots':[]}
fixture=server=browser=cdp=log=None; errors=[]; failure=None; REQUESTS=[]; ERRORS=[]; REQUEST_METHODS=[]
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)})
    print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value: raise RuntimeError(name)
try:
    fixture=php("$qa=require '../scripts/qa-dashboard-sma.php';echo json_encode(Illuminate\\Support\\Facades\\DB::transaction(fn()=>$qa->seed("+json.dumps(PASSWORD)+",'bank'))); ")
    (OUT/'fixture-ids.json').write_text(json.dumps(fixture,indent=2),encoding='utf8')
    def finance():
        return php('$id='+str(fixture['company_id'])+";echo json_encode(['cases'=>Illuminate\\Support\\Facades\\DB::table('reconciliation_cases')->where('company_id',$id)->count(),'allocations'=>Illuminate\\Support\\Facades\\DB::table('bank_allocations')->whereIn('bank_transaction_id',App\\Models\\BankTransaction::where('company_id',$id)->select('id'))->count()]);")
    baseline=finance()
    with socket.socket() as probe: probe.bind(('127.0.0.1',0)); port=probe.getsockname()[1]
    env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_DASHBOARD_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE='dashboard_qa_'+secrets.token_hex(8),FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_BANK_ASYNC_DISPLAY='false',FAROS_AR_WORKSPACE='true',FAROS_AP_WORKSPACE='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps({str(fixture['source_id']):'IDR'}))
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
    url='/dashboard?'+urllib.parse.urlencode({'mode':'operational','monitoring':0,'period_start':'2026-11-01','cutoff':'2026-11-02'})
    started=time.monotonic();nav(url)
    check('cold_financial_shows_pending_without_blocking_calculation',cdp.js('!!document.querySelector("[data-dashboard-display-pending]")'))
    result['cold_financial_navigation_seconds']=time.monotonic()-started
    capture('financial-preparing.png',1672,941)
    def prepare_queue():
        return php("Illuminate\\Support\\Facades\\Http::swap(new Illuminate\\Http\\Client\\Factory);Illuminate\\Support\\Facades\\Http::preventStrayRequests();$exit=Illuminate\\Support\\Facades\\Artisan::call('queue:work',['connection'=>'database','--queue'=>"+json.dumps(env['FAROS_BANK_BATCH_QUEUE'])+",'--stop-when-empty'=>true,'--sleep'=>1,'--tries'=>1,'--timeout'=>480]);Illuminate\\Support\\Facades\\Http::assertNothingSent();echo json_encode(['exit'=>$exit]);")
    check('existing_queue_prepares_financial_without_sap',prepare_queue()['exit']==0)
    wait('!document.querySelector("[data-dashboard-display-pending]") && !!document.querySelector("[data-dashboard-document-portfolios]")',45)
    check('financial_display_has_prepared_timestamp',cdp.js('!!document.querySelector("[data-dashboard-display-prepared]")'))
    check('customer_outstanding_available',cdp.js('document.querySelector("[data-document-module=ar] [data-document-outstanding]").textContent.includes("100.000")'))
    check('vendor_outstanding_available',cdp.js('document.querySelector("[data-document-module=ap] [data-document-outstanding]").textContent.includes("150.000")'))
    check('both_source_portfolios_verified',cdp.js('[...document.querySelectorAll(".dashboard-document-note")].filter(e=>e.textContent.includes("1/1 sumber terverifikasi")).length===2'))
    check('bank_progress_displays_signed_matching_population',cdp.js('document.querySelector(".v3-progress-row").textContent.includes('+json.dumps(str(fixture['matched'])+' / 2')+')'))
    check('matching_separate_from_approval',cdp.js('document.querySelector(".v3-progress-row").textContent.includes("approval terpisah")'))
    check('unavailable_forecast_has_concrete_requirement',cdp.js('document.body.textContent.includes("Forecast memerlukan bukti cut-off")'))
    capture('dashboard-desktop.png',1672,941)
    capture('dashboard-mobile.png',390,844)
    for module,value in [('ar','100.000'),('ap','150.000')]:
        path='/workspace/'+module+'?'+urllib.parse.urlencode({'mode':'operational','source_id':fixture['source_id'],'cutoff':'2026-11-02','currency':'IDR','balance_basis':'snapshot'})
        nav(path);wait('document.readyState==="complete" && !!document.querySelector(".ar-kpis")')
        check(module+'_detail_shows_same_native_balance',cdp.js('document.querySelector(".ar-kpis").textContent.includes('+json.dumps(value)+')'))
    nav(url.replace('2026-11-02','2026-11-03'));prepare_queue();wait('!!document.querySelector("[data-dashboard-document-portfolios]") && document.readyState==="complete"')
    check('pending_cutoff_does_not_reuse_older_balances',cdp.js('[...document.querySelectorAll("[data-document-outstanding]")].every(e=>e.textContent.includes("Belum tersedia"))'))
    check('pending_cutoff_has_explanation',cdp.js('document.body.textContent.includes("sedang mengantre atau diproses")'))
    capture('dashboard-pending-mobile.png',390,844)
    nav('/dashboard?mode=operational&cutoff=2026-11-02')
    check('monitoring_has_ready_or_preparing_portfolio',cdp.js('!!document.querySelector("[data-dashboard-display-pending], [data-dashboard-document-portfolios]")'))
    prepare_queue();wait('!document.querySelector("[data-dashboard-display-pending]") && !!document.querySelector("[data-dashboard-document-portfolios]")',45)
    check('monitoring_keeps_bank_period_and_portfolio',cdp.js('!!document.querySelector("[data-bank-monitoring-period]") && document.querySelector("[data-document-module=ar] [data-document-outstanding]").textContent.includes("100.000")'))
    capture('monitoring-desktop.png',1672,941)
    capture('monitoring-mobile.png',390,844)
    origin=cdp.js('performance.timeOrigin')
    cdp.js("(()=>{const a=document.createElement('a');a.href='/dashboard?mode=operational&monitoring=0&cutoff=2026-11-01';a.setAttribute('data-premium-nav','');document.querySelector('#main-content').append(a);a.click();return true})()")
    wait('!!document.querySelector("[data-dashboard-display-pending][data-polling]")',45)
    check('partial_navigation_mounts_display_poller',cdp.js('performance.timeOrigin===%s'%origin))
    cdp.js("Object.defineProperty(document,'hidden',{configurable:true,value:true});document.dispatchEvent(new Event('visibilitychange'));true")
    reads=cdp.js('performance.getEntriesByType("resource").filter(e=>e.initiatorType==="fetch" && e.name.includes("/dashboard")).length')
    time.sleep(5.5)
    check('hidden_page_pauses_dashboard_polling',cdp.js('performance.getEntriesByType("resource").filter(e=>e.initiatorType==="fetch" && e.name.includes("/dashboard")).length')==reads)
    cdp.js("Object.defineProperty(document,'hidden',{configurable:true,value:false});document.dispatchEvent(new Event('visibilitychange'));true")
    prepare_queue();wait('!document.querySelector("[data-dashboard-display-pending]") && !!document.querySelector("[data-dashboard-display-prepared]")',45)
    check('partial_navigation_pending_auto_refreshes_after_worker',True)
    check('dashboard_get_does_not_post_analysis',not any(r['method']=='POST' and '/documents/' in r['url'] and '/analysis' in r['url'] for r in REQUEST_METHODS))
    check('no_financial_finalization',finance()==baseline)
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
    if fixture and globals().get('env',{}).get('FAROS_BANK_BATCH_QUEUE','').startswith('dashboard_qa_'):
        try:
            result['owned_queue_cleanup']=php("$queue="+json.dumps(env['FAROS_BANK_BATCH_QUEUE'])+";Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue',$queue)->delete();echo json_encode(['remaining'=>Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue',$queue)->count()]);")
        except Exception: result['owned_queue_cleanup']=False
    if fixture:
        f={'company_ids':[fixture['company_id']],'account_ids':[fixture['account_id']],'source_ids':[fixture['source_id']],'actor_ids':[v['id'] for v in fixture['actors'].values()],'admin_id':fixture['actors']['admin']['id']}
        try: result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(f)) +",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception: result['qa_retired']=False
    result.update(failure=failure,javascript_errors=errors+ERRORS,processes_stopped=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None))
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure,'retired':result.get('qa_retired')}),flush=True)
    if failure or not result.get('qa_retired'): raise SystemExit(1)
