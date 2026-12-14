"""Isolated Testing UI: customer/vendor labels, private name search and escaping.
No SAP calls, real user credentials, automatic approval or local finance changes.
"""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/evidence/bank-business-partner/2026-12-12/browser'
OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php'); FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0); PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+code,text=True,cwd=APP,capture_output=True,timeout=180,creationflags=FLAGS)
    if p.returncode: raise RuntimeError('Guarded QA command failed')
    return json.loads(p.stdout)
result={'scope':'Synthetic Testing UI only; Production HTTP and independence tested separately','checks':[],'screenshots':[]}
fixture=server=browser=cdp=log=None; errors=[]; failure=None; REQUESTS=[]; ERRORS=[]; REQUEST_METHODS=[]
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)})
    print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value: raise RuntimeError(name)
try:
    fixture=php("$qa=require '../scripts/qa-bank-business-partner.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+",'bank')); ")
    (OUT/'fixture-ids.json').write_text(json.dumps(fixture,indent=2),encoding='utf8')
    def finance():
        return php('$id='+str(fixture['company_id'])+";echo json_encode(['cases'=>Illuminate\\Support\\Facades\\DB::table('reconciliation_cases')->where('company_id',$id)->count(),'allocations'=>Illuminate\\Support\\Facades\\DB::table('bank_allocations')->whereIn('bank_transaction_id',App\\Models\\BankTransaction::where('company_id',$id)->select('id'))->count()]);")
    baseline=finance()
    with socket.socket() as probe: probe.bind(('127.0.0.1',0)); port=probe.getsockname()[1]
    env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='sync',FAROS_V2_MATCHING='true',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_BANK_ASYNC_DISPLAY='false',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps({str(fixture['source_id']):'IDR'}))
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
    url='/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':fixture['account_id'],'snapshot_id':fixture['sap_snapshot_id'],'cutoff':'2026-11-02'})
    nav(url);wait('!!document.querySelector("[data-bank-workbench]")')
    check('candidate_action_visible',cdp.js('!!document.querySelector("[data-bank-candidate-analysis] form") && document.body.textContent.includes("Analisis Kandidat SAP")'))
    check('not_analyzed_is_distinct_from_unmatched_result',cdp.js('document.body.textContent.includes("Belum dianalisis")'))
    check('autoapproval_disabled',cdp.js('document.querySelector("[data-bank-workbench]").dataset.autoEnabled==="0"'))
    check('analysis_and_approval_explained',cdp.js('document.body.textContent.includes("Analisis kandidat terpisah dari review dan approval")'))
    capture('desktop-before.png',1672,941)
    check('read_get_did_not_create_financial_case_or_allocation',finance()==baseline)
    wait('!!document.querySelector("[data-ma-add]") && document.querySelector("[data-ma-loading]").hidden')
    cdp.js('document.querySelector("[data-ma-add]").click();true');wait('document.querySelector("[data-ma-picker]").open')
    cdp.js('document.querySelector("[data-ma-query]").value="QA Vendor";document.querySelector("[data-ma-search]").click();true')
    wait('document.querySelector("[data-ma-picker-rows]").textContent.includes("QA Vendor")')
    check('native_picker_search_by_partner_name',cdp.js('document.querySelector("[data-ma-picker-rows]").textContent.includes("Vendor") && document.querySelector("[data-ma-picker-rows]").textContent.includes("QA Vendor <script>")'))
    check('picker_html_name_cannot_execute',cdp.js('window.bpInjected!==true && !document.querySelector("[data-ma-picker-rows] script")'))
    check('partner_search_uses_post_body',any(r.get('method')=='POST' and '/bank/allocation-documents/search' in r.get('url','') and 'QA' not in r.get('url','') for r in REQUEST_METHODS))
    capture('vendor-search-mobile.png',390,844)
    check('display_search_created_no_financial_finalization',finance()==baseline)
    cdp.js('document.querySelector("[data-ma-close]").click();true')
    cdp.js('document.querySelector("[data-bank-candidate-analysis] form").requestSubmit();true');wait('document.readyState==="complete" && !!document.querySelector("[data-bank-workbench]") && document.body.textContent.includes("completed")')
    check('native_candidate_submit_completed',cdp.js('document.body.textContent.includes("completed") && document.body.textContent.includes("2/2 transaksi")'))
    check('candidate_analysis_created_no_financial_finalization',finance()==baseline)
    check('customer_name_and_type_on_candidate',cdp.js('document.querySelector(".wb-recommendation").textContent.includes("Customer") && document.querySelector(".wb-recommendation").textContent.includes("QA Customer Receipt")'))
    check('sap_identity_explained_separately',cdp.js('document.body.textContent.includes("mutasi bank diperiksa terpisah")'))
    capture('customer-desktop.png',1672,941,'.wb-recommendation')
    nav(url+'&bank_transaction_id='+str(fixture['transactions'][1]['id']));wait('!!document.querySelector(".wb-recommendation")')
    check('vendor_name_and_type_on_candidate',cdp.js('document.querySelector(".wb-recommendation").textContent.includes("Vendor") && document.querySelector(".wb-recommendation").textContent.includes("QA Vendor <script>")'))
    check('candidate_html_name_cannot_execute',cdp.js('window.bpInjected!==true && !document.querySelector(".wb-recommendation script")'))
    capture('vendor-desktop.png',1672,941,'.wb-recommendation');capture('vendor-mobile.png',390,844,'.wb-recommendation')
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
        f={'company_ids':[fixture['company_id']],'account_ids':[fixture['account_id']],'source_ids':[fixture['source_id']],'actor_ids':[v['id'] for v in fixture['actors'].values()],'admin_id':fixture['actors']['admin']['id']}
        try: result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(f)) +",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception: result['qa_retired']=False
    result.update(failure=failure,javascript_errors=errors+ERRORS,processes_stopped=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None))
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure,'retired':result.get('qa_retired')}),flush=True)
    if failure or not result.get('qa_retired'): raise SystemExit(1)
