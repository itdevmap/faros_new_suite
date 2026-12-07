"""Normal login, real automatic-approval worker, long-text layout and stored score breakdown in owned synthetic Testing only."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request, zipfile
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/bank-layout-score/2026-11-19/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
PRIVATE=APP/'storage/app/private/runtime'/('qa-manual-'+secrets.token_hex(6)+'.json')
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    wrapped=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}"
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=wrapped,text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
    if p.returncode:raise RuntimeError(p.stderr[-180:])
    return json.loads(p.stdout)
REQUESTS=[];ERRORS=[]
worker=None;worker_log=None;queue_name='qa_wb_'+secrets.token_hex(6);fixture=None;server=browser=cdp=log=None;result={'scope':'Synthetic Testing only; normal browser login; no actual SMA financial action or provider calls','checks':[],'screenshots':[],'requests':[]};failure=None
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1',8890))==0:raise RuntimeError('Owned port busy; existing process retained')
    fixture=php("$qa=require '../scripts/qa-bank-workbench.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
    PRIVATE.write_text(json.dumps(fixture),encoding='utf8')
    env=os.environ.copy();env.update(APP_ENV='testing',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='true',FAROS_BANK_MATCHING_QUEUE=queue_name,FAROS_BANK_BATCH_QUEUE=queue_name,FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
    log=(OUT/'server.log').open('w',encoding='utf8')
    server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:8890','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
    for _ in range(100):
        try:urllib.request.urlopen('http://127.0.0.1:8890/login',timeout=2).close();break
        except Exception:time.sleep(.1)
    worker_log=(OUT/'worker.log').open('w',encoding='utf8')
    worker=subprocess.Popen([PHP,'-d','memory_limit=512M','artisan','queue:work','database','--queue='+queue_name,'--timeout=600','--tries=1','--sleep=1'],cwd=APP,env=env,stdout=worker_log,stderr=subprocess.STDOUT,creationflags=FLAGS)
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
    def wait(expr,timeout=120):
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
    path='/workspace/bank?'+urllib.parse.urlencode({'mode':'operational','tab':'Matching','account_id':fixture['account_ids'][0],'snapshot_id':fixture['snapshot_id'],'cutoff':'2026-11-03','bank_transaction_id':fixture['transaction_ids'][0]})

    def check(name,passed):result['checks'].append({'name':name,'passed':bool(passed)})
    nav(path);wait('!!document.querySelector("[data-bank-workbench]")')
    wait('Array.from(document.querySelectorAll("[data-bank-transactions] tr[data-transaction-status]")).some(e=>e.dataset.transactionStatus==="MATCHED" && e.innerText.includes("Disetujui"))')
    state=cdp.js('Array.from(document.querySelectorAll("[data-bank-transactions] tr[data-transaction-status]")).map(e=>e.dataset.transactionStatus)')
    check('real_worker_automatically_published_one_approval_without_user_button',sorted(state)==['MATCHED','NEEDS_REVIEW','UNMATCHED'])
    check('detail_recommendations_and_evidence_visible',cdp.js('document.body.innerText.includes("Detail Mutasi Bank") && document.body.innerText.includes("Rekomendasi Kandidat SAP") && document.body.innerText.includes("Bukti & Referensi")'))
    nav(path+'&page=2')
    check('off_page_detail_retains_selected_allocation_target',cdp.js('document.querySelector("[data-bank-allocation-form] select").value==='+json.dumps(fixture['transaction_ids'][0])))
    cdp.js('document.querySelector("[data-use-bank-candidate]").click();true')
    check('off_page_candidate_exact_preview',cdp.js('document.querySelector("[data-allocation-remaining]").textContent==="0,0000"'))
    nav(path)
    with zipfile.ZipFile(ROOT/'docs/evidence/bank-layout-score/2026-11-19/source-before.zip') as archive:
        old_css=archive.read('faros-app/public/css/bank-workbench.css').decode('utf8')
    def stress_rows():
        cdp.js("""(()=>{const rows=[...document.querySelectorAll('[data-bank-transactions] tr[data-transaction-status]')];const descriptions=['TEST PANJANG: TRSF E-BANKING CR 0110/FTSCY/WS95271 Setoran tunai rekening perusahaan ','TEST PANJANG: BI-FAST DB TRANSFER KE 019 NOMOR REFERENSI PEMBAYARAN 12345678901234567890 ','REFERENSITANPASPA SI'.replaceAll(' ','')+'1234567890'.repeat(20)];rows.forEach((tr,i)=>{tr.children[1].querySelector('a').textContent=i<2?descriptions[i].repeat(3):descriptions[i];tr.children[2].textContent='IDR 1.234.567.890.123.456'});document.querySelector('[data-score-breakdown]').open=true;document.querySelector('.wb-explain').open=true;return true})()""")
    def layout_metrics():
        return cdp.js(r"""(()=>{const failures=[];let count=0;for(const tr of document.querySelectorAll('[data-bank-transactions] tr[data-transaction-status]')){for(const index of [1,2,3]){const td=tr.children[index],bounds=td.getBoundingClientRect(),range=document.createRange();range.selectNodeContents(index===1?td.querySelector('a'):td);for(const rect of range.getClientRects()){if(rect.width<1)continue;count++;if(rect.left<bounds.left-1||rect.right>bounds.right+1)failures.push({column:index+1,left:rect.left,right:rect.right,cellLeft:bounds.left,cellRight:bounds.right})}}}for(const badge of document.querySelectorAll('[data-bank-transactions] .wb-status')){const text=badge.firstChild;if(!text)continue;for(const word of text.textContent.matchAll(/\S+/g)){const r=document.createRange();r.setStart(text,word.index);r.setEnd(text,word.index+word[0].length);if([...r.getClientRects()].filter(b=>b.width>0).length>1)failures.push({column:4,reason:'status_word_split'})}}return {failures,rectangles:count,overflow:document.documentElement.scrollWidth>innerWidth}})()""")
    result['layout']=[]
    result['latency']=[]
    def click_tx(tx):cdp.js('Array.from(document.querySelectorAll("[data-bank-transactions] a[data-premium-nav]")).find(a=>new URL(a.href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)+').click();true')
    def selected(tx):return 'new URL(location.href).searchParams.get("bank_transaction_id")==='+json.dumps(tx)+' && !document.querySelector(".premium-shell-loading") && document.querySelector("#premium-shell")?.dataset.ready==="true"'
    for width,height in [(1672,1050),(1440,1000),(1024,900),(935,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False})
        times=[]
        for tx in fixture['transaction_ids'][1:]+[fixture['transaction_ids'][0]]:
            start=time.monotonic();click_tx(tx);wait(selected(tx));times.append(round(time.monotonic()-start,3))
        result['latency'].append({'width':width,'click_to_settled_seconds':times})
        # Recommendations and manual allocation use actual immutable candidate values.
        button=cdp.js('!!document.querySelector("[data-use-bank-candidate]")')
        if button:
            cdp.js('document.querySelector("[data-use-bank-candidate]").click();true')
            check('allocation_preview_exact_'+str(width),cdp.js('document.querySelector("[data-allocation-total]").textContent.includes("200.000") && document.querySelector("[data-allocation-remaining]").textContent==="0,0000"'))
            cdp.js('document.querySelector("[data-bank-allocation-form]").reset();true')
        stress_rows()
        score=cdp.js("""(()=>{const d=document.querySelector('[data-score-breakdown]');return {rows:d.querySelectorAll('tbody tr').length,sum:[...d.querySelectorAll('tbody tr')].reduce((s,r)=>s+Number(r.lastElementChild.textContent),0),heading:d.querySelector('summary').textContent}})()""")
        check('stored_score_components_sum_60_'+str(width),score['rows']==5 and score['sum']==60 and '60/100' in score['heading'])
        metrics=layout_metrics();result['layout'].append({'width':width,**metrics});check('long_text_nominal_status_stay_inside_cells_'+str(width),not metrics['failures'] and not metrics['overflow'])
        if width==1440:
            cdp.js("document.querySelectorAll('link').forEach(l=>{if(l.href.includes('bank-workbench.css'))l.disabled=true});const old=document.createElement('style');old.id='baseline-workbench-css';old.textContent="+json.dumps(old_css)+";document.head.appendChild(old);true")
            previous=layout_metrics();result['baseline_layout']=previous;check('original_css_reproduces_description_overlap',bool(previous['failures']))
            cdp.js("document.querySelector('#baseline-workbench-css').remove();document.querySelectorAll('link').forEach(l=>{if(l.href.includes('bank-workbench.css'))l.disabled=false});true")
            cdp.js("document.querySelector('[data-v3-sidebar-toggle]').click();true");time.sleep(.2)
            collapsed=layout_metrics();check('collapsed_sidebar_keeps_cells_separate',not collapsed['failures'] and not collapsed['overflow'])
            cdp.js("document.querySelector('[data-v3-sidebar-toggle]').click();true");time.sleep(.2)
        for stage,selector in [('list','[data-bank-transactions]'),('detail','#wb-detail-title')]:
            cdp.js('document.querySelector('+json.dumps(selector)+').scrollIntoView({block:"start"});true');time.sleep(.25)
            state=cdp.js('({overflow:document.documentElement.scrollWidth>innerWidth,uncompiled:/@include\\(|@if\\(/.test(document.body.innerText),sidebarRight:document.querySelector(".v3-sidebar").getBoundingClientRect().right})')
            name=f'workbench-{stage}-{width}.png';(OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append({'file':name,**state});check(name,not state['overflow'] and not state['uncompiled'] and (width>760 or state['sidebarRight']<=1))
    # Native status filter and page-size submit.
    cdp.js('document.querySelector(".wb-search select[name=matching_status]").value="MATCHED";document.querySelector(".wb-search").requestSubmit();true')
    wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true" && new URL(location.href).searchParams.get("matching_status")==="MATCHED"')
    check('status_filter_actual_matched_only',cdp.js('document.querySelectorAll("[data-bank-transactions] tr[data-transaction-status]").length===1 && document.querySelector("[data-bank-transactions] tr[data-transaction-status]").dataset.transactionStatus==="MATCHED"'))
    cdp.js('document.querySelector(".wb-list-footer select[name=per_page]").value="25";document.querySelector(".wb-list-footer form").requestSubmit();true')
    wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true" && new URL(location.href).searchParams.get("per_page")==="25"')
    check('native_page_size_preserves_status',cdp.js('new URL(location.href).searchParams.get("matching_status")==="MATCHED"'))
    check('approved_detail_is_not_manual_draft',cdp.js('!!document.querySelector(".wb-system-allocation") && !document.querySelector("[data-bank-allocation-form]")'))
    # Genuine same-session source selector POST still resets filters through the shared navigation.
    previous_revision=cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
    cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('sap:'+str(fixture['source_ids'][0]))+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
    wait('!document.querySelector(".premium-shell-loading") && document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-global-source]")?.dataset.sourceRevision!=='+json.dumps(previous_revision))
    check('native_source_post_revision_and_filter_reset',cdp.js('!new URL(location.href).searchParams.has("matching_status") && !new URL(location.href).searchParams.has("bank_transaction_id")'))
    check('no_runtime_js_errors',not errors)
    check('no_user_financial_action_posts',all(r['method'] in ['GET','HEAD'] or r['path'] in ['/login','/context/source','/bank/automation/request'] for r in result['requests']))
    proof=php("$sid="+str(fixture['source_ids'][0])+";echo json_encode(['cases'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',$sid)->count(),'approved'=>App\\Models\\ReconciliationCase::where('sap_data_source_id',$sid)->where('status','approved')->count(),'allocations'=>App\\Models\\BankAllocation::where('sap_data_source_id',$sid)->count(),'snapshots'=>App\\Models\\ReconciliationSnapshot::where('sap_data_source_id',$sid)->count(),'matching_status'=>App\\Models\\BankMatchCurrent::where('sap_data_source_id',$sid)->get()->groupBy('matching_status')->map->count()->all(),'queued_jobs'=>Illuminate\\Support\\Facades\\DB::table('jobs')->where('queue',"+json.dumps(queue_name)+")->count()]);")
    result['proof']=proof;check('one_real_approved_case_and_final_allocation_in_synthetic_testing',proof['approved']==1 and proof['cases']==1 and proof['allocations']==1 and proof['snapshots']==1 and proof['queued_jobs']==0)
except Exception as e:failure=type(e).__name__+': '+str(e)
finally:
    if cdp:
        try:cdp.call('Browser.close')
        except Exception:pass
    if browser:
        try:browser.wait(timeout=10)
        except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
    if worker:worker.terminate();worker.wait(timeout=15)
    if worker_log:worker_log.close()
    if server:server.terminate();server.wait(timeout=15)
    if log:log.close()
    if fixture:
        try:result['automation_disabled']=php("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-bank-workbench.php';echo json_encode($qa->disable($f));")
        except Exception as e:result['automation_disabled']=False
        try:result['qa_retired']=php("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception as e:result['qa_retired']=False;result['retirement_failure']=type(e).__name__
    result['failure']=failure;result['processes_stopped']=(worker is None or worker.poll() is not None) and (server is None or server.poll() is not None) and (browser is None or browser.poll() is not None);(OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps({'failure':failure,'checks_passed':sum(c['passed'] for c in result['checks']),'checks_failed':sum(not c['passed'] for c in result['checks']),'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}),flush=True)
    if failure or any(not c['passed'] for c in result['checks']) or not result.get('qa_retired') or not result.get('automation_disabled'):raise SystemExit(1)
