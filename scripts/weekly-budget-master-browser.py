"""Native Chrome visual/interaction evidence; read-only actual Blade, no financial POST."""
import ast,base64,json,os,re,shutil,subprocess,sys,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-budget-master/2026-12-17'
PRIVATE=ROOT/'faros-app/storage/app/private/weekly-budget-master-qa'
SYNTHETIC='synthetic' in sys.argv
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-budget-master-'));checks=[]
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
def wait(expression):
    for _ in range(150):
        if c.js(expression):return
        time.sleep(.05)
    raise RuntimeError(expression[:100])
def load(path):
    html=re.sub(r'<script\b(?![^>]*(?:data-weekly-state|data-budget-data))[^>]*>.*?</script>','',path.read_text(encoding='utf8'),flags=re.S|re.I).replace('http://127.0.0.1:8872/','http://127.0.0.1:8871/').replace('http://localhost/','http://127.0.0.1:8871/')
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
    wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    c.js('''window.qaPosts=[];window.fetch=async(url,options={})=>{qaPosts.push({url:String(url),method:options.method||"GET"});throw Error("Financial/network actions disabled in visual audit")};(async()=>{const m=await import("/js/weekly-workspace.js?qa-master-v1");m.mountWeeklyWorkspace(document);window.qaMounted=true;return true})()''')
    wait('window.qaMounted===true')
def capture(name):
    (OUT/name).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
    c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    for width in [1672,768,390]:
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False});c.js('window.qaMounted=false');load(OUT/'budget-synthetic.html' if SYNTHETIC else PRIVATE/'budget-actual.html')
        check(str(width)+'_six_kpis',c.js('document.querySelectorAll(".wcw-master-kpi").length===6'))
        check(str(width)+'_six_tabs',c.js('document.querySelectorAll(`nav[aria-label="Working Capital"] a`).length===6'))
        check(str(width)+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(str(width)+'_all_companies',c.js('document.querySelectorAll("[data-budget-company-row]").length')==(13 if SYNTHETIC else json.loads((OUT/'runtime.json').read_text())['companies']))
        capture(f'budget-{width}-'+('synthetic' if SYNTHETIC else 'actual')+'.png')
        for kind in ['opening','receipt','payment','projection','surplus','need']:
            c.js(f'document.querySelector(`[data-budget-open="{kind}"]`).click();true')
            check(str(width)+'_'+kind+'_drawer',c.js('!document.querySelector("[data-budget-drawer]").hidden'))
            check(str(width)+'_'+kind+'_within_viewport',c.js('document.querySelector("[data-budget-drawer]").getBoundingClientRect().right<=innerWidth+1'))
            c.js('document.querySelector("[data-budget-close]").click();true')
        c.js('document.querySelector("[data-budget-company-row] [data-budget-open=opening]").click();true')
        check(str(width)+'_company_context',c.js('!document.querySelector("#weekly-drawer-title").textContent.includes("Semua Perusahaan")'))
        capture(f'budget-drawer-{width}-'+('synthetic' if SYNTHETIC else 'actual')+'.png')
        check(str(width)+'_no_financial_request',c.js('qaPosts.length===0'))
    if not SYNTHETIC and 'all-tabs' in sys.argv:
        c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
        for slug in ['ringkasan','saldo-cut-off','funding-holding','budget-vs-actual','laporan']:
            c.js('window.qaMounted=false');load(PRIVATE/(slug+'-actual.html'))
            check(slug+'_rendered',c.js('document.querySelector("main").textContent.length>100'))
            check(slug+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            check(slug+'_no_financial_request',c.js('qaPosts.length===0'))
            capture(slug+'-1672-actual.png')
    if SYNTHETIC:
        c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False});c.js('window.qaMounted=false');load(OUT/'budget-synthetic.html')
        c.js('''window.qaWrites=[];window.fetch=async(url,options={})=>{if(options.method!=="POST")throw Error("Unexpected request");const payload=JSON.parse(options.body.get("plan_payload"));qaWrites.push(payload);return new Response(JSON.stringify({id:"00000000-0000-4000-8000-000000000001",revision:2,version:1,status:"draft",url:location.href}),{status:200,headers:{"Content-Type":"application/json"}})};document.querySelector("[data-budget-company-row] [data-budget-open=receipt]").click();true''')
        check('receipt_detail_scoped',c.js('document.querySelector("[data-budget-detail-content]").textContent.includes("Synthetic customer 0")'))
        capture('budget-receipts-1672-synthetic.png')
        c.js('document.querySelector("[data-budget-pane=payment]").click();true')
        check('payment_detail_scoped',c.js('document.querySelector("[data-budget-detail-content]").textContent.includes("Synthetic vendor 0")'))
        c.js('window.qaNavigation=[];document.addEventListener("click",e=>{const a=e.target.closest("a");if(a?.hidden&&a.hasAttribute("data-premium-nav")){e.preventDefault();e.stopImmediatePropagation();qaNavigation.push(a.href)}},true);document.querySelector("[data-budget-edit]").click();true')
        check('payment_editor_uses_ap_context',c.js('new URL(qaNavigation[0]).searchParams.get("invoice_module")==="ap"'))
        check('actual_link_has_selected_bank',c.js('new URL(document.querySelector("[data-budget-actual]").href).searchParams.get("bank_account_id")===String(JSON.parse(document.querySelector("[data-budget-data]").textContent).focus_bank)'))
        c.js('document.querySelector("[data-budget-pane=receipt]").click();document.querySelector("[data-budget-edit]").click();true')
        check('right_editor_open',c.js('!document.querySelector("[data-budget-edit-panel]").hidden'))
        c.js('document.querySelector("[data-weekly-invoice] [data-field=checked]").click();true');wait('qaWrites.length===1')
        check('partial_selection_saved',c.js('qaWrites[0].selections.some(l=>l.amount==="9000.0000")'))
        c.js('document.querySelector("[data-weekly-add-receipt]").click();const f=document.querySelector("[data-weekly-receipt-form]");f.elements.reference.value="UI-QA-REFUND-1";f.elements.description.value="Synthetic refund";f.elements.payee.value="Synthetic payer";f.elements.amount.value="123.1250";f.elements.non_ar.checked=true;f.requestSubmit();true');wait('qaWrites.length===2')
        check('manual_receipt_saved',c.js('qaWrites[1].receipts.length===1 && qaWrites[1].receipts[0].amount==="123.1250"'))
        check('main_kpi_live_updated',c.js('document.querySelector("[data-budget-kpi=receipt]").textContent.includes("915.009.130,75")'))
        c.js('document.querySelector("[data-weekly-add-expense]").click();const ef=document.querySelector("[data-weekly-expense-form]");ef.elements.description.value="Synthetic operational cost";ef.elements.category.value="utilities";ef.elements.amount.value="250.1250";ef.elements.non_ap.checked=true;ef.requestSubmit();true');wait('qaWrites.length===3')
        check('expense_saved_without_losing_receipt',c.js('qaWrites[2].receipts.length===1 && qaWrites[2].expenses.length===2'))
        check('daily_and_composition_live',c.js('document.querySelector("[data-budget-composition]").textContent.includes("Utilitas") && document.querySelectorAll("[data-budget-chart] svg").length===1'))
        check('no_nested_forms',c.js('!document.querySelector("form form")'))
        capture('budget-editor-1672-synthetic.png')
        c.js('document.querySelector("[data-budget-close]").click();document.querySelector(`[data-budget-open=projection][data-date="2026-12-17"]`).click();document.querySelector("[data-budget-detail-content] table button").click();document.querySelector("[data-budget-pane=receipt]").click();true')
        check('daily_filter_survives_pane_switch',c.js('document.querySelector("[data-budget-detail-content]").textContent.includes("Tanggal 2026-12-17") && document.querySelector("[data-budget-detail-content]").textContent.includes("61 transaksi")'))
        c.js('document.querySelector("[data-budget-close]").click();window.qaOldKpi=document.querySelector("[data-budget-kpi=opening]").textContent;document.querySelector("[data-budget-kpi=opening]").textContent="Rp 9.999.999.999.999.999,99";document.querySelector("[data-budget-open=opening]").click();true')
        wait('document.querySelector("[data-budget-kpi=opening]").scrollWidth<=document.querySelector("[data-budget-kpi=opening]").clientWidth+1')
        check('maximum_money_fits_without_truncation',c.js('document.querySelector("[data-budget-kpi=opening]").textContent==="Rp 9.999.999.999.999.999,99"'))
        c.js('document.querySelector("[data-budget-kpi=opening]").textContent=qaOldKpi;document.querySelector("[data-budget-close]").click();true')
    (OUT/('browser-synthetic.json' if SYNTHETIC else 'browser-actual.json')).write_text(json.dumps({'provenance':('Synthetic13company61account Testing fixture; draft network mocked, no SAP/finance writes.' if SYNTHETIC else 'Read-only authorized local actual Blade; not signed-in browser UAT.')+' Native Chrome1672x941/768/390.','checks':checks},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-budget-master-'):shutil.rmtree(p,ignore_errors=True)
