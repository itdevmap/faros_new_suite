"""Isolated Testing UI: candidate metadata typography; no financial approval.
No SAP calls, real user credentials, automatic approval or local finance changes.
"""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/evidence/report-loading/2026-12-13/browser'
OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php'); FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0); PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try {"+code+"} catch (Throwable $e) {echo json_encode(['qa_error_class'=>get_class($e),'qa_error_file'=>basename($e->getFile()),'qa_error_line'=>$e->getLine(),'qa_error_reason'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():null]);exit(1);}",text=True,cwd=APP,capture_output=True,timeout=240,creationflags=FLAGS,env=globals().get("env",os.environ.copy()))
    if p.returncode: raise RuntimeError('Guarded QA command failed: '+p.stdout.strip()[:500])
    return json.loads(p.stdout)
result={'scope':'Synthetic Testing native cold/ready Report Center, real isolated database display queue; no SAP or financial approval','checks':[],'screenshots':[]}
fixture=server=browser=cdp=log=None; errors=[]; failure=None; REQUESTS=[]; ERRORS=[]; REQUEST_METHODS=[]
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)})
    print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value: raise RuntimeError(name)
try:
    fixture=php("$qa=require '../scripts/qa-dashboard-sma.php';echo json_encode(Illuminate\\Support\\Facades\\DB::transaction(fn()=>$qa->seed("+json.dumps(PASSWORD)+",'bank'))); ")
    role=php("$actor=App\\Models\\User::findOrFail("+str(fixture['actors']['maker']['id'])+");$role=App\\Models\\Role::create(['code'=>'qa_report_'.bin2hex(random_bytes(6)),'label'=>'Synthetic report browser']);$codes=array_unique(array_merge(app(App\\Services\\Reporting\\ReportRegistry::class)->rights('bank'),app(App\\Services\\Reporting\\ReportRegistry::class)->rights('ar'),['reports.capture']));$role->permissions()->sync(App\\Models\\Permission::whereIn('code',$codes)->pluck('id'));$actor->roles()->attach($role);echo json_encode(['id'=>$role->id]);")
    fixture['report_role_id']=role['id']
    (OUT/'fixture-ids.json').write_text(json.dumps(fixture,indent=2),encoding='utf8')
    def finance():
        return php('$id='+str(fixture['company_id'])+";echo json_encode(['cases'=>Illuminate\\Support\\Facades\\DB::table('reconciliation_cases')->where('company_id',$id)->count(),'allocations'=>Illuminate\\Support\\Facades\\DB::table('bank_allocations')->whereIn('bank_transaction_id',App\\Models\\BankTransaction::where('company_id',$id)->select('id'))->count()]);")
    baseline=finance()
    with socket.socket() as probe: probe.bind(('127.0.0.1',0)); port=probe.getsockname()[1]
    env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_REPORT_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE='report_qa_'+secrets.token_hex(8),FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_BANK_ASYNC_DISPLAY='false',FAROS_AR_WORKSPACE='true',FAROS_AP_WORKSPACE='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps({str(fixture['source_id']):'IDR'}))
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
    wait('document.readyState==="complete" && document.querySelector("[data-global-source]")?.dataset.sourceId==='+json.dumps(str(fixture['source_id'])))
    url='/reports?'+urllib.parse.urlencode({'mode':'operational','kind':'bank','period_start':'2026-11-01','cutoff':'2026-11-02'})
    started=time.monotonic();nav(url)
    check('cold_report_shows_pending',cdp.js('!!document.querySelector("[data-report-display-pending]")'))
    result['cold_navigation_seconds']=time.monotonic()-started
    check('cold_report_does_not_offer_capture',cdp.js('![...document.querySelectorAll("button")].some(e=>e.textContent.trim()==="Simpan Snapshot")'))
    check('pending_totals_remain_unknown',cdp.js('[...document.querySelectorAll(".v3-kpi strong")].every(e=>e.textContent.includes("Belum tersedia"))'))
    nav(url)
    count=php("echo json_encode(['count'=>Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue',"+json.dumps(env['FAROS_BANK_BATCH_QUEUE'])+")->count()]);")
    check('repeated_gets_share_one_queued_preparation',count['count']==1)
    capture('report-preparing-desktop.png',1672,941)
    def prepare_queue():
        return php("Illuminate\\Support\\Facades\\Http::swap(new Illuminate\\Http\\Client\\Factory);Illuminate\\Support\\Facades\\Http::preventStrayRequests();$exit=Illuminate\\Support\\Facades\\Artisan::call('queue:work',['connection'=>'database','--queue'=>"+json.dumps(env['FAROS_BANK_BATCH_QUEUE'])+",'--stop-when-empty'=>true,'--sleep'=>1,'--tries'=>1,'--timeout'=>480]);Illuminate\\Support\\Facades\\Http::assertNothingSent();echo json_encode(['exit'=>$exit]);")
    check('report_prepared_by_existing_worker_without_sap',prepare_queue()['exit']==0)
    wait('!document.querySelector("[data-report-display-pending]") && document.body.textContent.includes("Laporan terverifikasi disiapkan")',60)
    check('automatic_get_refresh_shows_verified_result',True)
    check('ready_report_offers_capture',cdp.js('!![...document.querySelectorAll("button")].some(e=>e.textContent.trim()==="Simpan Snapshot")'))
    check('prepared_time_visible',cdp.js('document.body.textContent.includes("Laporan terverifikasi disiapkan")'))
    capture('report-ready-desktop.png',1672,941)
    capture('report-ready-mobile.png',390,844)
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    nav(url+'&page=2&history_page=2')
    check('pagination_reuses_prepared_report',cdp.js('!document.querySelector("[data-report-display-pending]")'))
    cdp.js("[...document.querySelectorAll('.control-tabs a')].find(e=>e.href.includes('kind=ar')).click();true")
    wait('location.search.includes("kind=ar") && !!document.querySelector("[data-report-display-pending]")')
    wait('document.querySelector("[data-report-display-pending]")?.dataset.polling==="1"',15)
    check('partial_tab_navigation_mounts_report_poller',cdp.js('document.querySelector("[data-report-display-pending]").dataset.polling==="1"'))
    cdp.js("Object.defineProperty(document,'hidden',{configurable:true,value:true});document.dispatchEvent(new Event('visibilitychange'));true")
    reads=cdp.js('performance.getEntriesByType("resource").filter(e=>e.initiatorType==="fetch" && e.name.includes("/reports")).length');time.sleep(6)
    check('hidden_tab_pauses_report_polling',cdp.js('performance.getEntriesByType("resource").filter(e=>e.initiatorType==="fetch" && e.name.includes("/reports")).length')==reads)
    cdp.js("Object.defineProperty(document,'hidden',{configurable:true,value:false});document.dispatchEvent(new Event('visibilitychange'));true")
    cdp.js('window.__qaFetch=window.fetch;window.fetch=(...args)=>String(args[0]).includes("/reports")?Promise.reject(new Error("qa-network")):window.__qaFetch(...args);true')
    wait('!document.querySelector("[data-report-display-retry]").hidden',15)
    check('failed_refresh_exposes_retry',cdp.js('document.body.textContent.includes("Periksa worker Rekonsiliasi")'))
    cdp.js('window.fetch=window.__qaFetch;document.querySelector("[data-report-display-retry]").click();true')
    check('ar_tab_prepared_without_sap',prepare_queue()['exit']==0)
    wait('!document.querySelector("[data-report-display-pending]") && document.body.textContent.includes("Laporan terverifikasi disiapkan")',60)
    check('partial_navigation_auto_refreshes_after_worker',True)
    nav(url.replace('2026-11-02','2026-11-03'))
    wait('!!document.querySelector("[data-report-display-pending]")')
    cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision="qa-source-changed";true')
    reads=cdp.js('performance.getEntriesByType("resource").filter(e=>e.initiatorType==="fetch" && e.name.includes("/reports")).length');time.sleep(6)
    check('changed_source_revision_cancels_old_poll',cdp.js('performance.getEntriesByType("resource").filter(e=>e.initiatorType==="fetch" && e.name.includes("/reports")).length')==reads)
    nav(url)
    check('refresh_does_not_post_capture_or_approve',not any(r['method']=='POST' and ('/reports' in r['url'] or '/approve' in r['url']) for r in REQUEST_METHODS))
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
    if fixture and globals().get('env',{}).get('FAROS_BANK_BATCH_QUEUE','').startswith('report_qa_'):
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
