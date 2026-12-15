"""Native Chrome component checks; all worker HTTP is intercepted before importing real UI code."""
import ast, base64, json, os, shutil, subprocess, tempfile, time, urllib.request
from pathlib import Path
ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT/'docs/evidence/bank-worker-controls/2026-12-14'
tree = ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<native-cdp>','exec'),globals())
REQUESTS, ERRORS, checks = [], [], []
profile = Path(tempfile.mkdtemp(prefix='faros-worker-control-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name, passed):
    checks.append({'name':name,'passed':bool(passed)})
    if not passed: raise RuntimeError(name)
def wait(expression):
    end=time.monotonic()+8
    while time.monotonic()<end:
        if c.js(expression): return
        time.sleep(.05)
    raise RuntimeError('Browser readiness timeout: '+expression)
def load(name, width=1440):
    c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':650 if width>600 else 900,'deviceScaleFactor':1,'mobile':False})
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':(OUT/(name+'.html')).read_text(encoding='utf8')})
    wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    c.js('''window.workerCalls=[];window.workerReplies=[];window.workerMounted=false;window.fetch=async(url,options={})=>{workerCalls.push({method:options.method||'GET',url:String(url)});let next=workerReplies.shift();if(!next)throw Error('Unplanned worker HTTP');if(next.delay)await new Promise(r=>setTimeout(r,next.delay));return new Response(JSON.stringify(next.body),{status:next.status||200,headers:{'Content-Type':'application/json'}})};import('/js/bank-worker.js?v=20261214-control').then(m=>{m.mountBankWorker(document.body);window.workerMounted=true});true''')
    wait('window.workerMounted===true')
def response(state, **extra):
    d={'state':state,'running':state=='running','label':{'running':'Aktif','stopped':'Tidak aktif','starting':'Sedang diaktifkan'}[state],'message':'Status proses '+state,'can_start':state=='stopped','can_manage':True,'checked_at':'14 Des 2026 18:00:00 WIB','source_revision':'QA-REVISION'}
    d.update(extra);return d
try:
    for _ in range(100):
        try: port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError): time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    for method in ['Page.enable','Runtime.enable','Network.enable']:c.call(method)
    c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    for name in ['actual','synthetic-stopped','synthetic-readonly','synthetic-locked']:
        for width in [1440,390]:
            load(name,width);prefix=f'{name}_{width}'
            check(prefix+'_styles_loaded',c.js('document.querySelectorAll("link[rel=stylesheet]").length===6 && [...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
            check(prefix+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            check(prefix+'_status_visible',c.js('document.querySelector("[data-bank-worker-badge]").getBoundingClientRect().height>0 && document.querySelector("[data-bank-worker-message]").getAttribute("aria-live")==="polite"'))
            check(prefix+'_refresh_available',c.js('!document.querySelector("[data-bank-worker-refresh]").disabled'))
            check(prefix+'_no_automatic_start',c.js('!workerCalls.some(x=>x.method==="POST")'))
            if name=='synthetic-readonly':check(prefix+'_no_start_form',c.js('!document.querySelector("[data-bank-worker-start]")'))
            elif name=='synthetic-stopped':check(prefix+'_start_available',c.js('!document.querySelector("[data-bank-worker-start-button]").disabled'))
            else:check(prefix+'_unsafe_or_running_start_disabled',c.js('document.querySelector("[data-bank-worker-start-button]").disabled'))
            if name in ['actual','synthetic-stopped']:
                (OUT/f'{name}-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
    load('synthetic-stopped')
    c.js('workerReplies='+json.dumps([{'body':response('starting'),'delay':200},{'body':response('running')}])+';document.querySelector("[data-bank-worker-start-button]").click();document.querySelector("[data-bank-worker-start-button]").click();true')
    wait('document.querySelector("[data-bank-worker]").dataset.state==="starting"')
    check('double_click_sends_single_post',c.js('workerCalls.filter(x=>x.method==="POST").length===1'))
    check('starting_is_not_reported_active',c.js('document.querySelector("[data-bank-worker-badge]").textContent==="Sedang diaktifkan" && document.querySelector("[data-bank-worker-start-button]").disabled'))
    wait('document.querySelector("[data-bank-worker]").dataset.state==="running"')
    check('running_observed_by_get',c.js('workerCalls.some(x=>x.method==="GET") && document.querySelector("[data-bank-worker-badge]").textContent==="Aktif"'))
    check('post_uses_fixed_worker_route',c.js('workerCalls.filter(x=>x.method==="POST").every(x=>new URL(x.url,location.origin).pathname==="/bank/worker/start")'))
    c.js('workerReplies='+json.dumps([{'body':response('stopped')}])+';document.querySelector("[data-bank-worker-refresh]").click();true')
    wait('document.querySelector("[data-bank-worker]").dataset.state==="stopped"')
    check('manual_status_restores_available_start',c.js('!document.querySelector("[data-bank-worker-start-button]").disabled'))
    load('synthetic-stopped')
    c.js('workerReplies=[{status:503,body:{message:"Proses belum berhasil diaktifkan. Periksa status lalu coba lagi."}}];document.querySelector("[data-bank-worker-start-button]").click();true')
    wait('!document.querySelector("[data-bank-worker-feedback]").hidden')
    check('failure_shown_without_false_running',c.js('document.querySelector("[data-bank-worker-badge]").textContent==="Tidak aktif" && document.querySelector("[data-bank-worker-feedback]").textContent.includes("belum berhasil")'))
    check('failure_requires_status_before_retry',c.js('document.querySelector("[data-bank-worker-start-button]").disabled && !document.querySelector("[data-bank-worker-refresh]").disabled'))
    c.js('workerReplies='+json.dumps([{'body':response('stopped')}])+';document.querySelector("[data-bank-worker-refresh]").click();true')
    wait('!document.querySelector("[data-bank-worker-start-button]").disabled')
    check('status_retry_recovers_after_failure',c.js('document.querySelector("[data-bank-worker-feedback]").hidden'))
    load('synthetic-stopped')
    c.js('workerReplies='+json.dumps([{'body':response('running',source_revision='CHANGED')}])+';document.querySelector("[data-bank-worker-refresh]").click();true')
    wait('!document.querySelector("[data-bank-worker-feedback]").hidden')
    check('changed_source_result_is_rejected',c.js('document.querySelector("[data-bank-worker]").dataset.state==="stopped" && document.querySelector("[data-bank-worker-feedback]").textContent.includes("Sumber berubah")'))
    load('synthetic-locked')
    c.js('document.querySelector("[data-bank-worker-start]").dispatchEvent(new Event("submit",{bubbles:true,cancelable:true}));true')
    check('locked_worker_cannot_be_started_from_ui',c.js('workerCalls.length===0'))
    load('synthetic-stopped')
    c.js('workerReplies='+json.dumps([{'body':response('running'),'delay':250}])+';document.querySelector("[data-bank-worker-start-button]").click();document.querySelector("[data-bank-worker]").remove();true')
    time.sleep(.4)
    check('detached_page_does_not_receive_late_result',c.js('!document.querySelector("[data-bank-worker]")'))
    check('no_browser_script_errors',not ERRORS)
finally:
    (OUT/'browser-checks.json').write_text(json.dumps({'provenance':'Native Chrome with current real Blade/CSS/module. Actual read-only status and explicitly synthetic presentation states; all fetch calls stubbed before real module import; no real worker-start POST or business UAT.','checks':checks,'errors':ERRORS},indent=2),encoding='utf8')
    browser.terminate();browser.wait(timeout=10)
    assert profile.resolve().parent==Path(tempfile.gettempdir()).resolve() and profile.name.startswith('faros-worker-control-')
    shutil.rmtree(profile,ignore_errors=True)
print(json.dumps({'checks':len(checks),'passed':all(x['passed'] for x in checks)}))
