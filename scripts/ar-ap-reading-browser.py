"""Isolated native Testing AR/AP UI; no SAP calls, finance posting or approvals."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/ar-ap-reading/2026-12-13/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());".replace('\\\\','\\')
def php(code):
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){echo json_encode(['qa_error_class'=>get_class($e),'qa_error_file'=>basename($e->getFile()),'qa_error_line'=>$e->getLine(),'qa_error_reason'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():null]);exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS,env=globals().get('env',os.environ.copy()))
    if p.returncode:raise RuntimeError('Guarded QA command failed: '+p.stdout[:450])
    return json.loads(p.stdout)
result={'scope':'Native isolated Testing AR/AP; synthetic capacity/cancel/DP/unknown fields; no SAP or finance approval','checks':[],'screenshots':[]};fixture=server=browser=cdp=log=None;failure=None;REQUESTS=[];ERRORS=[];METHODS=[]
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)})
    print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value:raise RuntimeError(name)
try:
    fixture=php("$q=require '../scripts/qa-ar-ap-reading.php';echo json_encode(Illuminate\\Support\\Facades\\DB::transaction(fn()=>$q->seed("+json.dumps(PASSWORD)+")));".replace('\\\\','\\'))
    (OUT/'fixture-ids.json').write_text(json.dumps(fixture,indent=2),encoding='utf-8')
    def finance():return php("$id="+str(fixture['company_id'])+";echo json_encode(['cases'=>Illuminate\\Support\\Facades\\DB::table('reconciliation_cases')->where('company_id',$id)->count(),'ar_claims'=>Illuminate\\Support\\Facades\\DB::table('ar_allocation_claims')->where('company_id',$id)->count(),'ap_claims'=>Illuminate\\Support\\Facades\\DB::table('ap_allocation_claims')->where('company_id',$id)->count()]);".replace('\\\\','\\'))
    baseline=finance()
    with socket.socket() as probe:probe.bind(('127.0.0.1',0));port=probe.getsockname()[1]
    own_queue='reading_qa_'+secrets.token_hex(8);env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_AR_WORKSPACE='true',FAROS_AP_WORKSPACE='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_AR_AUTOMATIC_APPROVAL='false',FAROS_DASHBOARD_ASYNC_DISPLAY='false',FAROS_BANK_ASYNC_DISPLAY='false',FAROS_BANK_BATCH_QUEUE=own_queue,FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps({str(fixture['source_id']):'IDR'}))
    log=(OUT/'server.log').open('w',encoding='utf-8');server=subprocess.Popen([PHP,'-d','memory_limit=128M','-S',f'127.0.0.1:{port}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
    for _ in range(100):
        try:urllib.request.urlopen(f'http://127.0.0.1:{port}/login',timeout=2).close();break
        except Exception:time.sleep(.1)
    tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf-8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
    source=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method')=='Network.requestWillBeSent':\n                METHODS.append({'method':message['params']['request']['method'],'path':urllib.parse.urlparse(message['params']['request']['url']).path})")
    exec(compile(source,'<native-cdp>','exec'),globals())
    profile=Path(tempfile.mkdtemp(prefix='faros-reading-qa-'));browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try:debug=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
    def wait(expression,timeout=60):
        end=time.monotonic()+timeout
        while time.monotonic()<end:
            try:
                if cdp.js(expression):return
            except RuntimeError:pass
            time.sleep(.1)
        raise RuntimeError('Native UI readiness timeout: '+expression[:90])
    def nav(path):
        origin=cdp.js('performance.timeOrigin');cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{port}'+path});wait('performance.timeOrigin!=='+repr(origin)+' && document.readyState==="complete"')
    def path(module,**query):return '/workspace/'+module+'?'+urllib.parse.urlencode({'mode':'operational','source_id':fixture['source_id'],'cutoff':'2026-11-02','currency':'IDR','balance_basis':'snapshot',**query})
    def capture(name,width=1672,selector=None):
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':width<600});cdp.js('document.querySelector('+json.dumps(selector)+').scrollIntoView({block:"start"});true' if selector else 'scrollTo(0,0);true');time.sleep(.3)
        check(name+'_no_horizontal_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'));(OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name)
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':1000,'deviceScaleFactor':1,'mobile':False})
    nav(path('ar',tab='Dashboard AR'));wait('!!document.querySelector("#email")');cdp.js("document.querySelector('#email').value="+json.dumps(fixture['actors']['maker']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true");wait('location.pathname==="/workspace/ar" && !!document.querySelector("[data-global-source]")')
    cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:"+json.dumps('sap:'+str(fixture['source_id']))+"})}).then(r=>window.readingContextReady=r.ok);true");wait('window.readingContextReady===true')
    for module in ['ar','ap']:
        offset=0 if module=='ar' else 100
        nav(path(module,tab='Dashboard '+module.upper()));wait('!!document.querySelector(".ar-kpis")')
        check(module+'_known_native_subtotals_are_visible_and_qualified',cdp.js('document.querySelectorAll(".ar-kpi")[0].textContent.includes("75.000") && document.querySelectorAll(".ar-kpi")[0].textContent.includes("Subtotal diketahui") && document.querySelectorAll(".ar-kpi")[2].textContent.includes("75.000")'))
        check(module+'_cancel_not_in_review_or_active_denominator',cdp.js('document.querySelector(".ar-progress").textContent.includes("4 invoice aktif") && document.querySelector(".ar-progress").textContent.includes("1 cancel dikecualikan")'))
        capture(module+'-dashboard.png')
        nav(path(module,tab='Matching Workspace',selected=fixture['rows'][module][str(13+offset)]));wait('!!document.querySelector(".ar-detail-facts")')
        check(module+'_native_net_amount_and_due_visible_without_historical_settlement',cdp.js('document.querySelector(".ar-detail").textContent.includes("100.000") && document.querySelector(".ar-detail").textContent.includes("75.000") && document.querySelector(".ar-detail").textContent.includes("Neto SAP setelah uang muka") && document.querySelector(".ar-detail").textContent.includes("2026-11-01")'))
        nav(path(module,tab='Matching Workspace',matching_status='DISCREPANCY',selected=fixture['rows'][module][str(11+offset)]));wait('!!document.querySelector(".ar-detail-facts")')
        check(module+'_discrepancy_shows_exact_conflict_values',cdp.js('document.querySelector(".ar-detail").textContent.includes("Rincian selisih sumber SAP") && document.querySelector(".ar-detail").textContent.includes("100.000") && document.querySelector(".ar-detail").textContent.includes("50.000")'))
        check(module+'_conflict_cannot_be_submitted_as_match',cdp.js('![...document.querySelectorAll(".ar-detail button[type=submit]")].some(b=>!b.disabled && /Cocokkan|Usulkan/.test(b.textContent))'))
        capture(module+'-conflict.png',selector='[data-document-reading-conflicts]')
        nav(path(module,tab='Matching Workspace',matching_status='EXCLUDED',selected=fixture['rows'][module][str(12+offset)]));wait('!!document.querySelector(".ar-detail-facts")')
        check(module+'_cancel_document_status_and_amount_visible',cdp.js('document.querySelector(".ar-detail").textContent.includes("CANCELLATION_DOCUMENT") && document.querySelector(".ar-detail").textContent.includes("200.000") && document.querySelector(".ar-detail").textContent.includes("dikecualikan dari pencocokan")'))
        check(module+'_cancel_has_no_matching_matrix_or_enabled_actions',cdp.js('!document.querySelector(".ar-detail").textContent.includes("Hasil Penelusuran Otomatis SAP") && !document.querySelector(".ar-detail").textContent.includes("Rekomendasi Kandidat dari SAP") && !document.querySelector("#ar-source-matrix") && ![...document.querySelectorAll(".ar-detail-buttons button")].some(b=>!b.disabled)'))
        capture(module+'-cancel-mobile.png',390,'.ar-detail')
        nav(path(module,tab='Incoming Payments' if module=='ar' else 'Outgoing Payments',matching_status='UNMATCHED'));wait('!!document.querySelector(".ar-invoice-list")')
        check(module+'_unmatched_payment_exposes_only_real_available_cash',cdp.js('document.querySelector(".ar-invoice-list tbody").textContent.includes("50.000") && !document.querySelector(".ar-invoice-list tbody").textContent.includes("100.000")'))
        nav(path(module,tab='Outstanding '+module.upper()));wait('!!document.querySelector(".ar-invoice-list")');check(module+'_outstanding_excludes_cancel_but_retains_unknown',cdp.js('!document.querySelector(".ar-invoice-list tbody").textContent.includes("CANCELLATION_DOCUMENT") && document.querySelector(".ar-invoice-list tbody").textContent.includes("Belum tersedia")'))
        nav(path(module,tab=module.upper()+' Aging',due_state='OVERDUE'));wait('!!document.querySelector(".ar-invoice-list")');check(module+'_due_filter_selects_readable_native_invoice',cdp.js('document.querySelector(".ar-invoice-list tbody").textContent.includes("75.000")'))
    check('no_finance_cases_or_claims_created',finance()==baseline)
    check('no_browser_javascript_errors',not ERRORS)
    check('only_login_and_source_selection_posts',all(x['method']=='GET' or x['path'] in ['/login','/context/source'] for x in METHODS))
except Exception as error:
    failure=str(error);raise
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
        try:
            php("Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue',"+json.dumps(own_queue)+")->delete();echo json_encode(true);".replace('\\\\','\\'))
            result['retired']=php("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$q=require '../scripts/qa-v2-workload.php';echo json_encode($q->retire($f));")
        except Exception as error:result['retirement_error']=str(error)
    result['failure']=failure;result['passed']=failure is None and bool(result['checks']) and all(x['passed'] for x in result['checks']) and result.get('retired',False);result['request_methods']=METHODS
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps({'passed':result['passed'],'checks':len(result['checks']),'failure':failure}),flush=True)
