"""Native Chrome visual/interaction evidence; read-only actual Blade, no financial POST."""
import ast,base64,json,os,re,shutil,subprocess,sys,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/kmk-liquidity/2026-12-18'
PRIVATE=ROOT/'faros-app/storage/app/private/kmk-liquidity-qa'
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
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False});c.js('window.qaMounted=false');load(PRIVATE/'budget.html')
        check(str(width)+'_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(str(width)+'_kmk_summary',c.js('document.querySelector("[data-kmk-summary]").textContent.includes("9.912.511.399,13")'))
        check(str(width)+'_signed_source_still_visible',c.js('document.querySelector("[data-kmk-summary]").textContent.includes("-9.912.511.399,13")'))
        check(str(width)+'_map_cash_not_negative',c.js('document.querySelector(`[data-budget-company-row="4"] [data-budget-open="opening"]`).textContent.includes("125.265.587,31")'))
        capture(f'budget-{width}-actual.png')
        c.js('document.querySelector(`[data-budget-company-row="4"] [data-budget-open="opening"]`).click();true')
        check(str(width)+'_drawer_both_cash_and_debt',c.js('document.querySelector("[data-budget-detail-content]").textContent.includes("KMK digunakan")&&document.querySelector("[data-budget-detail-content]").textContent.includes("9.912.511.399,13")'))
        capture(f'drawer-{width}-actual.png');c.js('document.querySelector("[data-budget-close]").click();true')
        check(str(width)+'_no_financial_request',c.js('qaPosts.length===0'))
    c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    for slug in ['ringkasan','cutoff','funding']:
        load(PRIVATE/(slug+'.html'));check(slug+'_kmk_disclosure',c.js('!!document.querySelector("[data-kmk-summary]")'))
        if slug=='cutoff':
            check('admin_designation_is_current_kmk',c.js('document.querySelector(`form[action$="/15/liquidity"] select`).value==="kmk"'))
            check('designation_form_binds_source_revision',c.js('document.querySelector(`form[action$="/15/liquidity"] input[name="_source_revision"]`).value==="REDACTED"'))
            c.js('const f=document.querySelector(`form[action$="/15/liquidity"]`);f.closest("details").open=true;f.scrollIntoView({block:"center"});true')
        if slug=='funding':check('kmk_source_and_target_disabled',c.js('[...document.querySelectorAll(`[data-weekly-funding-form] select option[value="15"]`)].length===2&&[...document.querySelectorAll(`[data-weekly-funding-form] select option[value="15"]`)].every(o=>o.disabled)'))
        if slug=='funding':check('kmk_excluded_from_holding_bank_suggestions',c.js('!JSON.parse(document.querySelector("[data-weekly-funding-form]").dataset.holdingBanks).includes(15)'))
        capture(slug+'-1672-actual.png');check(slug+'_no_financial_request',c.js('qaPosts.length===0'))
    # Controlled browser-only fixture: retain the actual signed account balance and isolate one account.
    # Synthetic plan amounts below never leave this document and never modify source/approval data.
    c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    raw=(PRIVATE/'budget.html').read_text(encoding='utf8');match=re.search(r'(<script[^>]*data-budget-data[^>]*>)(.*?)(</script>)',raw,re.S)
    data=json.loads(match[2]);bank=next(b for b in data['companies']['4']['banks'] if b['id']==15);g=data['accounts']['15'];g.update({'name':'MAP - browser fixture','banks':[bank]});data['companies']={'4':g};data['all']=g;data['focus_company']=4;data['focus_bank']=15
    fixture=PRIVATE/'browser-fixture.html';fixture.write_text(raw[:match.start(2)]+json.dumps(data)+raw[match.end(2):],encoding='utf8');load(fixture)
    def event(receipt='0.0000',expense='0.0000'):
        state={'minimum_cash':'0.0000','restricted_cash':None,'selections':[],'receipts':([] if receipt=='0.0000' else [{'id':'QA_RECEIPT','date':'2026-12-14','amount':receipt,'category':'other_receipt','reference':'BROWSER ONLY','payee':'QA'}]),'expenses':([] if expense=='0.0000' else [{'id':'QA_EXPENSE','date':'2026-12-15','amount':expense,'category':'operational','description':'BROWSER ONLY'}])}
        c.js('document.querySelector("[data-weekly-workspace]").dispatchEvent(new CustomEvent("weekly-budget-changed",{detail:'+json.dumps({'bank':15,'state':state})+'}));true');time.sleep(.1)
    event('10000000.0000');check('receipt_reduces_used_kmk_without_creating_cash',c.js('document.querySelector(`[data-budget-kpi="projection"]`).textContent.includes("Rp 0,00")'))
    c.js('document.querySelector(`[data-budget-open="projection"]`).click();true')
    check('drawer_used_amount_is_repaid_first',c.js('document.querySelector("[data-budget-detail-content]").textContent.includes("9.902.511.399,13")'))
    c.js('document.querySelector("[data-budget-close]").click();true');event('10000000.0000','20000000.0000')
    check('additional_credit_is_separate_and_unverified',c.js('document.querySelector("[data-kmk-additional] strong").textContent.includes("10.000.000,00")'))
    check('additional_credit_does_not_trigger_holding_topup',c.js('document.querySelector(`[data-budget-kpi="need"]`).textContent.includes("Rp 0,00")'))
    check('daily_table_recalculates_cash_and_kmk',c.js('document.querySelectorAll(".wcw-daily-table tbody tr")[1].cells[8].textContent.includes("9.922.511.399,13")'))
    check('additional_credit_marks_incomplete',c.js('document.querySelector(`[data-budget-company-row="4"] .wcw-badge`).textContent.includes("INCOMPLETE")'))
    event('10012511399.1300');check('only_receipt_excess_becomes_positive_cash',c.js('document.querySelector(`[data-budget-kpi="projection"]`).textContent.includes("100.000.000,00")'))
    check('all_browser_draft_changes_unpersisted',c.js('qaPosts.length===0'))
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Native Chrome actual read-only authorized Blade, plus isolated browser-only draft fixture. No financial POST, no business UAT claim.','checks':checks},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-budget-master-'):shutil.rmtree(p,ignore_errors=True)
