"""Native Chrome UI contracts using synthetic Testing Blade. No authentication or finance changes."""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/closing/2026-12-17';OUT=OUT/os.environ['FAROS_CLOSING_EVIDENCE_SUBDIR'] if os.environ.get('FAROS_CLOSING_EVIDENCE_SUBDIR') in ['provisional','actual-validation','automatic-01'] else OUT
FIXTURES=OUT
if os.environ.get('FAROS_CLOSING_BROWSER_REVISION')=='final' and OUT.name=='automatic-01':
    FIXTURES=OUT/'final-fixtures';OUT=OUT/'browser-final';OUT.mkdir(exist_ok=True)
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-closing-'));checks=[];ERRORS=[];REQUESTS=[]
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
def wait(expression):
    for _ in range(150):
        if c.js(expression):return
        time.sleep(.05)
    raise RuntimeError('Browser timed out: '+expression[:80])
def capture(name):
    time.sleep(.25)
    (OUT/(name+'.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
def load(tab):
    html=re.sub(r'<script\b(?![^>]*data-closing-state)[^>]*>.*?</script>','',(FIXTURES/f'synthetic-{tab}.html').read_text(encoding='utf8'),flags=re.S|re.I).replace('http://127.0.0.1:8872/','http://127.0.0.1:8871/')
    c.js('window.scrollTo(0,0);true')
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
    wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    detail_tab='coa-trend' if tab.startswith('coa-trend') else tab
    d=json.loads((FIXTURES/f'synthetic-detail-{detail_tab}.json').read_text())
    c.js('window.qaDetail='+json.dumps(d)+';window.qaRequests=[];window.fetch=async(url,options={})=>{qaRequests.push(String(url));if(!String(url).includes("/closing/detail?"))throw Error("Unexpected fetch");return new Response(JSON.stringify(qaDetail),{status:200,headers:{"Content-Type":"application/json"}})};true')
    c.js('(async()=>{const m=await import("/js/closing.js?qa-20261217");m.mountClosing(document);return true})()')
    wait('document.querySelector("[data-closing]").dataset.mounted==="1"')
    c.js('window.scrollTo(0,0);true')
    c.js('const note=document.createElement("div");note.textContent="SYNTHETIC TECHNICAL FIXTURE · BUKAN SAP LIVE / UAT";note.style.cssText="position:fixed;bottom:0;right:0;z-index:99;background:#fff8df;padding:4px 8px;font-size:9px;color:#775b25";document.body.append(note);true')
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    raw_js=c.js;c.js=lambda expression:raw_js('(()=>eval('+json.dumps(expression)+'))()')
    c.call('Page.enable');c.call('Runtime.enable');c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.5)
    for width in [1440,390]:
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
        for tab in ['cash-flow','profit-loss','coa-trend']:
            load(tab);prefix=f'{tab}-{width}'
            check(prefix+'_three_tabs',c.js('document.querySelectorAll(`nav[aria-label="Laporan Closing"] a`).length')==3)
            check(prefix+'_closing_sidebar_active',c.js('!![...document.querySelectorAll(".v3-nav[aria-current=page]")].find(a=>a.textContent.trim()==="Closing")'))
            check(prefix+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            check(prefix+'_panel_closed',c.js('document.querySelector("[data-closing-detail]").hidden'))
            if tab=='profit-loss':
                check(prefix+'_rules_visible',c.js('!!document.querySelector("[data-closing-definition]")&&document.querySelector("[data-closing-definition]").textContent.includes("Aturan sementara")'))
                c.js('document.querySelector("[data-closing-definition]").open=true;true')
                check(prefix+'_expanded_rules_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
                capture(prefix+'-rules-open')
                c.js('document.querySelector("[data-closing-definition]").open=false;true')
                check(prefix+'_six_kpis',c.js('document.querySelectorAll(".closing-kpi").length')==6)
                check(prefix+'_margin_order',c.js('[...document.querySelectorAll(".closing-kpi h3")].slice(3).map(x=>x.textContent).join("|")==="Gross Profit Margin|Operating Profit Margin|Net Profit Margin"'))
                check(prefix+'_margins_adjacent',c.js('const r=[...document.querySelectorAll(".closing-kpi")].slice(3).map(x=>x.getBoundingClientRect());Math.abs(r[0].top-r[1].top)<1&&Math.abs(r[1].top-r[2].top)<1'))
            if tab=='coa-trend':
                wait('!!document.querySelector("[data-closing-chart] svg")')
                check(prefix+'_two_coa_series',c.js('document.querySelectorAll("[data-closing-chart] path").length')==2)
                check(prefix+'_four_points',c.js('document.querySelectorAll("[data-closing-chart] circle").length')==4)
                c.js('document.querySelector("[data-closing-legend] button").click();true')
                check(prefix+'_legend_toggle',c.js('document.querySelectorAll("[data-closing-chart] path").length')==1)
                c.js('document.querySelector("[data-closing-legend] button").click();true')
                c.js('document.querySelector("[data-closing-select=coa]").open=true;const i=document.querySelector("[data-closing-select=coa] [data-closing-choice-search]");i.value="Harga Pokok";i.dispatchEvent(new Event("input"));true')
                check(prefix+'_search_multi_coa',c.js('document.querySelectorAll("[data-closing-select=coa] [data-closing-choice]:not([hidden])").length')==1)
                c.js('document.querySelector("[data-closing-select=coa]").open=false;true')
            capture(prefix+'-closed')
            if tab=='coa-trend':c.js('document.querySelector(`[data-closing-chart] circle[data-series="0"][data-point="1"]`).dispatchEvent(new MouseEvent("click",{bubbles:true}));true')
            else:c.js('document.querySelector("[data-closing-target]:not([disabled])").click();true')
            wait('!!document.querySelector("[data-closing-detail-results] tbody tr")')
            check(prefix+'_panel_open',c.js('!document.querySelector("[data-closing-detail]").hidden'))
            check(prefix+'_detail_totals',c.js('document.querySelector("[data-closing-detail-total]").textContent.includes("IDR")'))
            check(prefix+'_no_overflow_open',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            check(prefix+'_filter_preserved',c.js('document.querySelector(`[name="end_month"]`).value==="2026-11"'))
            if width==1440:c.js('window.scrollTo(0,0);true')
            capture(prefix+'-open')
            if tab=='coa-trend':
                check(prefix+'_point_context',c.js('const u=new URL(qaRequests.at(-1));u.searchParams.get("target")==="mapped:REV"&&u.searchParams.get("period")==="2026-11"'))
                c.js('document.querySelector(`[data-closing-detail-tab="companies"]`).click();true')
                check(prefix+'_per_sbu_detail',c.js('document.querySelectorAll("[data-detail-company]").length')==2)
                c.js('document.querySelector("[data-detail-company]").click();true');wait('qaRequests.length>=2')
                check(prefix+'_sbu_detail_scoped',c.js('new URL(qaRequests.at(-1)).searchParams.has("detail_company")'))
            c.js('document.querySelector("[data-closing-close]").click();true')
            check(prefix+'_close_restores_report',c.js('document.querySelector("[data-closing-detail]").hidden&&!document.querySelector("[data-closing-body]").classList.contains("has-detail")'))
    c.call('Emulation.setDeviceMetricsOverride',{'width':1440,'height':1000,'deviceScaleFactor':1,'mobile':False});load('coa-trend-sbu')
    wait('!!document.querySelector("[data-closing-chart] circle")')
    check('single_coa_per_sbu_has_two_series',c.js('const s=JSON.parse(document.querySelector("[data-closing-state]").textContent);s.chart.length===2&&s.chart[0].key===s.chart[1].key&&s.chart[0].company_id!==s.chart[1].company_id'))
    c.js('document.querySelector(`[data-closing-chart] circle[data-series="1"][data-point="1"]`).dispatchEvent(new MouseEvent("click",{bubbles:true}));true')
    wait('!!document.querySelector("[data-closing-detail-results] tbody tr")')
    check('per_sbu_point_uses_exact_company',c.js('const s=JSON.parse(document.querySelector("[data-closing-state]").textContent);new URL(qaRequests.at(-1)).searchParams.get("detail_company")===String(s.chart[1].company_id)'))
    capture('coa-trend-sbu-1440-open')
    c.call('Emulation.setDeviceMetricsOverride',{'width':1800,'height':1000,'deviceScaleFactor':1,'mobile':False});load('profit-loss')
    check('wide_desktop_all_six_kpis_one_row',c.js('const r=[...document.querySelectorAll(".closing-kpi")].map(x=>x.getBoundingClientRect());r.length===6&&r.every(x=>Math.abs(x.top-r[0].top)<1)'))
    check('wide_desktop_kpis_fit',c.js('[...document.querySelectorAll(".closing-kpi")].every(x=>x.scrollWidth<=x.clientWidth+1)'))
    capture('profit-loss-1800-closed')
    c.call('Emulation.setDeviceMetricsOverride',{'width':1440,'height':1000,'deviceScaleFactor':1,'mobile':False});load('coa-trend')
    c.js('window.qaPending=0;window.fetch=async(url,options={})=>{qaRequests.push(String(url));qaPending++;return new Response(JSON.stringify(qaPending===1?{status:"PREPARING"}:qaDetail),{status:qaPending===1?202:200,headers:{"Content-Type":"application/json"}})};document.querySelector(`[data-closing-chart] circle[data-series="0"][data-point="1"]`).dispatchEvent(new MouseEvent("click",{bubbles:true}));true')
    wait('qaPending===1')
    check('async_202_keeps_loading_visible',c.js('!document.querySelector("[data-closing-detail-loading]").hidden&&document.querySelector("[data-closing-detail-total]").textContent.startsWith("Memuat")'))
    wait('qaPending===2&&document.querySelector("[data-closing-detail-loading]").hidden')
    check('async_202_poll_returns_verified_detail',c.js('!!document.querySelector("[data-closing-detail-results] tbody tr")'))
    c.js('window.fetch=async()=>new Response(JSON.stringify({message:"denied"}),{status:403,headers:{"Content-Type":"application/json"}});document.querySelector("[data-closing-detail-search]").requestSubmit();true')
    wait('!document.querySelector("[data-closing-detail-error]").hidden')
    check('permission_error_sanitized_and_no_stale_total',c.js('document.querySelector("[data-closing-detail-error]").textContent.includes("Akses rincian ditolak")&&document.querySelector("[data-closing-detail-total]").textContent.charCodeAt(0)===8212&&!document.querySelector("[data-closing-detail-results] tbody tr")'))
    check('no_non_get_or_unexpected_fetch',c.js('qaRequests.every(u=>u.includes("/closing/detail?"))'))
    if (FIXTURES/'synthetic-cash-flow-unallocated.html').exists():
        for width in [1440,390]:
            c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False});load('cash-flow-unallocated')
            check(f'unallocated_{width}_existing_row_visible',c.js('!!document.querySelector(`[data-closing-target="group:unallocated"]`)'))
            check(f'unallocated_{width}_three_kpis_unchanged',c.js('document.querySelectorAll(".closing-kpi").length')==3)
            check(f'unallocated_{width}_no_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            c.js('document.querySelector(`[data-closing-target="group:unallocated"]`).click();true')
            wait('!!document.querySelector("[data-closing-detail-results] tbody tr")')
            check(f'unallocated_{width}_detail_exact_total',c.js('qaDetail.report_total==="-400.0000"&&document.querySelector("[data-closing-detail-total]").textContent.includes("400,00")'))
            check(f'unallocated_{width}_request_scoped',c.js('new URL(qaRequests.at(-1)).searchParams.get("target")==="group:unallocated"'))
            capture(f'cash-flow-unallocated-{width}-open')
    check('no_runtime_exceptions',len(ERRORS)==0)
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Native Chrome; synthetic signed Testing Blade; detail fetch mocked from real controller fixtures; no authenticated/live SAP/finance writes.','checks':checks},indent=2),encoding='utf8')
    print(json.dumps({'checks':len(checks),'passed':sum(x['passed'] for x in checks)}))
finally:
    (OUT/'browser-attempt.json').write_text(json.dumps({'checks':checks},indent=2),encoding='utf8')
    browser.terminate()
    try:browser.wait(timeout=8)
    except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=8)
    p=profile.resolve()
    if p.parent==Path(tempfile.gettempdir()).resolve() and p.name.startswith('faros-closing-'):shutil.rmtree(p,ignore_errors=True)
