"""Read-only browser checks of synthetic workflow states, guarded Testing DB."""
import ast, base64, json, os, secrets, shutil, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent; APP=ROOT/'faros-app'; OUT=ROOT/'docs/evidence/statement-workflow-ui/2026-12-12/browser'; OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php'); FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0); PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
    wrapped="try{"+code+"}catch(Throwable $e){echo json_encode(['_qa_error'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException?$e->getMessage():null]);}"
    p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+wrapped,text=True,cwd=APP,capture_output=True,timeout=180,creationflags=FLAGS)
    if p.returncode: raise RuntimeError('Guarded fixture/read failed')
    data=json.loads(p.stdout)
    if isinstance(data,dict) and '_qa_error' in data: raise RuntimeError('Guarded QA error: '+json.dumps(data))
    return data
REQUESTS=[]; ERRORS=[]; result={'scope':'Synthetic Testing; read-only browser after existing-workflow fixture setup','checks':[],'screenshots':[]}; fixture=server=browser=cdp=log=None; failure=None
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)}); print(('PASS ' if value else 'FAIL ')+name,flush=True)
    if not value: raise RuntimeError(name)
try:
    fixture=php("$qa=require '../scripts/qa-statement-workflow-ui.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
    def finance():
        return php('echo json_encode(array_map(fn($t)=>Illuminate\\Support\\Facades\\DB::table($t)->count(),["statement_approvals","approved_statement_snapshots","bank_transactions","bank_allocations"]));')
    baseline=finance()
    with socket.socket() as probe: probe.bind(('127.0.0.1',0)); port=probe.getsockname()[1]
    env=os.environ.copy(); env.update(APP_ENV='testing',QUEUE_CONNECTION='database')
    log=(OUT/'server.log').open('w',encoding='utf8'); server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S',f'127.0.0.1:{port}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
    for _ in range(100):
        try: urllib.request.urlopen(f'http://127.0.0.1:{port}/login',timeout=2).close(); break
        except Exception: time.sleep(.1)
    tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8')); nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']; exec(compile(ast.unparse(ast.Module(body=nodes,type_ignores=[])),'<owned-cdp>','exec'),globals())
    profile=Path(tempfile.mkdtemp(prefix='faros-workflow-status-')); chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
    for _ in range(100):
        try: debug=(profile/'DevToolsActivePort').read_text().splitlines()[0]; break
        except (OSError,IndexError): time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{debug}/json')); cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page')); cdp.socket.settimeout(45)
    for method in ['Page.enable','Runtime.enable','Network.enable']: cdp.call(method)
    def wait(expr,timeout=50):
        deadline=time.monotonic()+timeout
        while time.monotonic()<deadline:
            try:
                if cdp.js(expr): return
            except RuntimeError: pass
            time.sleep(.1)
        raise RuntimeError('Readiness timeout: '+expr)
    def nav(path):
        origin=cdp.js('performance.timeOrigin'); cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{port}'+path}); wait('performance.timeOrigin!=='+repr(origin)+' && document.readyState==="complete"')
    def page(state=None,tab=None):
        q={'module':'statements','mode':'operational','environment':'Testing','tab':tab or ('Review & Approval' if state else 'Riwayat')}
        if state: q['statement_id']=fixture['documents'][state]['statement_id']
        nav('/workspace/statements?'+urllib.parse.urlencode(q)); wait('document.querySelector("#premium-shell")?.dataset.ready==="true"')
    def screenshot(name,width=1672,height=941,detail=False):
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600}); time.sleep(.2)
        cdp.js('document.querySelector(".ops-workflow-panel").scrollIntoView({block:"start"});true' if detail else 'scrollTo(0,0);true'); time.sleep(.2)
        (OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data'])); result['screenshots'].append(name)
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    nav('/login'); wait('!!document.querySelector("#email")'); cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true"); wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
    page()
    check('history_has_all_five_distinct_workflow_states',cdp.js('(()=>{const s=[...document.querySelectorAll(".ops-workflow-compact")].map(e=>e.dataset.workflowStatus);return '+json.dumps(list(fixture['documents']))+'.every(x=>s.includes(x))})()'))
    check('page_summary_scope_and_counts_are_explicit',cdp.js('document.body.textContent.includes("Ringkasan 5 dokumen pada halaman ini") && [...document.querySelectorAll(".ops-workflow-page-summary strong")].map(e=>e.textContent).join(",")==="1,1,1,2"'))
    check('history_kpi_shows_page_approval_count_instead_of_unselected_document',cdp.js('document.body.textContent.includes("1 disetujui") && document.body.textContent.includes("Dokumen pada halaman ini; sesuai filter")'))
    check('history_has_review_and_approval_staff_and_wib',cdp.js('document.querySelector(".ops-workflow-compact[data-workflow-status=approved]").textContent.includes("QA Accounting Reviewer") && document.querySelector(".ops-workflow-compact[data-workflow-status=approved]").textContent.includes("QA Finance Approver") && document.querySelector(".ops-workflow-compact[data-workflow-status=approved]").textContent.includes("WIB")'))
    screenshot('history-desktop.png')
    # Exercise native SPA navigation from the status link.
    cdp.js('document.querySelector(".ops-workflow-compact[data-workflow-status=approved] a").click();true'); wait('document.querySelector(".ops-workflow-panel[data-workflow-status=approved]") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
    check('history_link_opens_approved_detail_in_spa',cdp.js('document.querySelectorAll(".ops-workflow-steps .is-done").length===3'))
    check('approved_detail_hides_repeat_approval_forms',cdp.js('!document.querySelector(".ops-approval-actions") && document.querySelector(".ops-workflow-panel").textContent.includes("Disetujui untuk rekonsiliasi")'))
    check('approval_is_distinguished_from_matching',cdp.js('document.querySelector(".ops-workflow-footnote").textContent.includes("ditampilkan terpisah di menu Rekonsiliasi Bank")'))
    screenshot('approved-desktop.png',detail=True); screenshot('approved-mobile.png',390,844,True)
    check('mobile_approved_panel_has_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth && document.querySelector(".ops-workflow-panel").getBoundingClientRect().right<=innerWidth'))
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    for state in ['submitted','reviewed','changes_requested','draft']:
        page(state); check('detail_status_'+state,cdp.js('document.querySelector(".ops-workflow-panel").dataset.workflowStatus==='+json.dumps(state)))
        expected={'submitted':1,'reviewed':2,'changes_requested':0,'draft':0}[state]
        check('completed_stage_count_'+state,cdp.js('document.querySelectorAll(".ops-workflow-steps .is-done").length==='+str(expected)))
        if state=='submitted':
            check('maker_is_told_to_use_an_independent_reviewer',cdp.js('document.querySelector(".ops-workflow-next").textContent.includes("reviewer yang berbeda")')); screenshot('waiting-review-desktop.png',detail=True)
        if state=='reviewed': screenshot('waiting-approval-desktop.png',detail=True)
        if state=='changes_requested': screenshot('returned-desktop.png',detail=True)
    page('approved','Spreadsheet Mapping'); check('workflow_panel_present_in_mapping',cdp.js('!!document.querySelector(".ops-workflow-panel[data-workflow-status=approved]")'))
    check('read_views_did_not_change_finance_or_approval_counts',finance()==baseline)
    check('no_runtime_javascript_errors',not ERRORS)
    cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true"); wait('location.pathname==="/login"')
except Exception as error:
    failure=type(error).__name__+': '+str(error)
    if cdp:
        try: (OUT/'failure.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
        except Exception: pass
finally:
    if fixture is None and (OUT.parent/'fixture-checkpoint.json').exists():
        fixture=json.loads((OUT.parent/'fixture-checkpoint.json').read_text())
    if cdp:
        try: cdp.call('Browser.close')
        except Exception: pass
    if browser:
        try: browser.wait(timeout=10)
        except subprocess.TimeoutExpired: browser.terminate(); browser.wait(timeout=10)
    if server: server.terminate(); server.wait(timeout=10)
    if log: log.close()
    if fixture:
        try: result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(fixture))+",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
        except Exception: result['qa_retired']=False
    result['failure']=failure; result['javascript_errors']=ERRORS; result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None)
    (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8'); print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failure':failure,'retired':result.get('qa_retired')}),flush=True)
    if failure or not result.get('qa_retired'): raise SystemExit(1)
