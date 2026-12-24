import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/weekly-budget-master/2026-12-17/before'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-weekly-single-tab-'));checks=[]
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
def wait(expression):
    for _ in range(100):
        if c.js(expression):return
        time.sleep(.05)
    raise RuntimeError('Browser condition timed out: '+expression[:60])
def load(module,state=None):
    html=re.sub(r'<script\b(?![^>]*data-weekly-state)[^>]*>.*?</script>','',(OUT/f'budget-{module}.html').read_text(encoding='utf8'),flags=re.S|re.I).replace('http://127.0.0.1:8872/','http://127.0.0.1:8871/')
    if state is not None:html=re.sub(r'(<script[^>]*data-weekly-state[^>]*>).*?(</script>)',lambda m:m[1]+json.dumps(state)+m[2],html,flags=re.S)
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
    wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
    c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    for module in ['ar','ap']:
        for width in [1672,390]:
            c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False});load(module)
            prefix=f'{module}-{width}'
            check(prefix+'_six_tabs',c.js('document.querySelectorAll(`nav[aria-label="Working Capital"] a`).length')==6)
            check(prefix+'_removed_tabs_absent',c.js('![...document.querySelectorAll(`nav[aria-label="Working Capital"] a`)].some(x=>["Rencana AR","Rencana AP","Forecast"].includes(x.textContent.trim()))'))
            check(prefix+'_budget_active',c.js('document.querySelector(`nav[aria-label="Working Capital"] [aria-current=page]`).textContent.trim()==="Budget Mingguan"'))
            check(prefix+'_no_duplicate_inner_tabs',c.js('!document.querySelector(".wcw-inner-tabs")'))
            check(prefix+'_invoice_type',c.js('document.querySelector("[data-weekly-invoice-results]").dataset.module')==module)
            check(prefix+'_one_editor_and_expenses',c.js('document.querySelectorAll("[data-weekly-editor]").length===1 && !!document.querySelector("[data-weekly-add-expense]")'))
            check(prefix+'_projection_in_same_page',c.js('!!document.getElementById("weekly-projection")'))
            check(prefix+'_no_nested_forms',c.js('!document.querySelector("form form")'))
            check(prefix+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            (OUT/f'budget-{prefix}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False});load('ar')
    c.js('''window.qaWrites=[];window.qaNavigation=[];window.fetch=async(url,options={})=>{if(options.method!=="POST")throw Error("Unexpected request");const payload=JSON.parse(options.body.get("plan_payload"));qaWrites.push(payload);return new Response(JSON.stringify({id:"00000000-0000-4000-8000-000000000001",revision:1,version:1,status:"draft",url:location.href}),{status:200,headers:{"Content-Type":"application/json"}})};document.addEventListener("click",e=>{const a=e.target.closest("a");if(a?.hidden&&a.hasAttribute("data-premium-nav")){e.preventDefault();e.stopImmediatePropagation();qaNavigation.push(a.href)}},true);true''')
    c.js('(async()=>{const m=await import("/js/weekly-workspace.js?qa-single-tab");window.qaMount=m.mountWeeklyWorkspace;qaMount(document);return true})()')
    c.js('document.querySelector("[data-weekly-invoice] [data-field=checked]").click();document.querySelector("[data-weekly-invoice-kind] [name=invoice_module]").value="ap";document.querySelector("[data-weekly-invoice-kind]").requestSubmit();true')
    wait('qaWrites.length===1 && qaNavigation.length===1')
    check('ar_saved_before_invoice_kind_navigation',c.js('qaWrites[0].selections.length===1 && qaWrites[0].selections[0].module==="ar" && new URL(qaNavigation[0]).searchParams.get("invoice_module")==="ap" && new URL(qaNavigation[0]).searchParams.get("tab")==="Budget Mingguan"'))
    state=c.js('qaWrites[0]');load('ap',state);c.js('qaMount(document);document.querySelector("[data-weekly-invoice] [data-field=checked]").click();true')
    wait('qaWrites.length===2')
    check('both_ar_ap_selections_preserved',c.js('JSON.stringify(qaWrites[1].selections.map(x=>x.module))===JSON.stringify(["ar","ap"])'))
    c.js('document.querySelector("[data-weekly-add-expense]").click();const f=document.querySelector("[data-weekly-expense-form]");f.elements.description.value="Synthetic unified non-AP cost";f.elements.amount.value="1250";f.elements.non_ap.checked=true;f.requestSubmit();true')
    wait('qaWrites.length===3')
    check('expense_saved_with_ar_and_ap',c.js('qaWrites[2].expenses.length===1 && qaWrites[2].selections.length===2 && qaWrites[2].expenses[0].amount==="1250.0000"'))
    check('single_editor_live_totals',c.js('document.querySelector("[data-weekly-expense-rows]").textContent.includes("Synthetic unified non-AP cost") && document.querySelector("[data-wcw-total=ar]").textContent.includes("9.000") && document.querySelector("[data-wcw-total=ap]").textContent.includes("9.000")'))
    check('only_mocked_draft_posts',c.js('qaWrites.length===3'))
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Synthetic Testing Blade/controller contracts, native Chrome1672/390; draft POST/navigation mocked in browser, no live finance or SAP.','checks':checks},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-weekly-single-tab-'):shutil.rmtree(p,ignore_errors=True)
