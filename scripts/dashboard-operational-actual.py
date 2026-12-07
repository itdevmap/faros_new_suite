"""Read-only authenticated Dashboard audit; only normal global-context session POSTs.
No credentials, headers, cookies or financial request bodies are collected.
Leaves the authorized audit browser open for inspection.
"""
import ast, base64, json, os, socket, struct, tempfile, time, urllib.parse, urllib.request
from pathlib import Path
from final_premium_transport import stable_cdp

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-operational-verification/2026-11-18'
URL='http://127.0.0.1:8871'
CHECKS=[]; REQUESTS=[]; ERRORS=[]; METHODS=[]; SCREENS=[]; MATRIX=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace("REQUESTS.append(message['params']['request']['url'])", "REQUESTS.append(message['params']['request']['url']); METHODS.append({'method':message['params']['request']['method'],'path':urllib.parse.urlsplit(message['params']['request']['url']).path})")
exec(compile(src,'<audit-transport>','exec'),globals())
meta=json.loads((Path(tempfile.gettempdir())/'faros-dashboard-v3-20261118-active.json').read_text())
profile=Path(meta['profile']).resolve()
assert profile.parent==Path(tempfile.gettempdir()).resolve() and profile.name.startswith('faros-dashboard-v3-audit-')
port=(profile/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen('http://127.0.0.1:'+port+'/json'))
page=next(p for p in pages if p.get('type')=='page' and p.get('url','').startswith(URL))
cdp=stable_cdp(CDP)(page['webSocketDebuggerUrl']);cdp.socket.settimeout(45)
for name in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(name)
cdp.call('Network.setCacheDisabled',{'cacheDisabled':True})
cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})

def check(name,passed,detail=None):
    CHECKS.append({'name':name,'status':'PASS' if passed else 'FAIL','detail':detail})

def wait(expr):
    for _ in range(800):
        if cdp.js(expr):return
        time.sleep(.025)
    raise RuntimeError('Readiness timeout: '+stage)

def navigate(path):
    cdp.call('Page.navigate',{'url':URL+path})
    wait('!!document.querySelector("#premium-shell[data-ready=true]")')
    assert cdp.js('location.pathname!=="/login"'), 'Audit session requires normal user login'

def state():
    return cdp.js('''(()=>{const f=document.querySelector('[data-global-source]');return {
        path:location.pathname,canonical:document.querySelector('[data-canonical-page]')?.dataset.canonicalPage,
        contract:document.querySelector('[data-canonical-page]')?.dataset.pageContract,
        source:f?.elements.source_choice.value,company:f?.elements.context_company_id.value,
        environment:f?.dataset.sourceEnvironment,sourceId:f?.dataset.sourceId,
        label:document.querySelector('.v3-simulation-label')?.textContent,
        dates:[...document.querySelectorAll('[data-dashboard-period-filter] input[type=date]')].map(e=>({name:e.name,value:e.value})),
        kpis:[...document.querySelectorAll('.v3-kpis>a')].map(e=>({path:new URL(e.href).pathname,text:e.innerText})),
        panels:[...document.querySelectorAll('[data-geometry]')].map(e=>({key:e.dataset.geometry,x:Math.round(e.getBoundingClientRect().x),y:Math.round(e.getBoundingClientRect().y),width:Math.round(e.getBoundingClientRect().width),height:Math.round(e.getBoundingClientRect().height)})),
        overflow:document.documentElement.scrollWidth>innerWidth,
        legacy:!!document.querySelector('[data-operational-dashboard],.workspace-shell,.legacy-dashboard'),
        chartPoints:document.querySelectorAll('[data-live-chart] circle').length,
        budgetWeeks:document.querySelector('[data-live-budget-week]')?.options.length,
        assets:[...document.querySelectorAll('link[rel=stylesheet]')].map(e=>new URL(e.href).pathname)
    }})()''')

def snapshot(name,top=True):
    cdp.js('''(()=>{let s=document.getElementById('audit-mask');if(!s){s=document.createElement('style');s.id='audit-mask';s.textContent='.v3-avatar,#v3-profile-menu,.v3-activity-list p,.v3-activity-list time{filter:blur(6px)}';document.head.append(s)}return true})()''')
    if top:cdp.js('window.scrollTo(0,0);true')
    time.sleep(.25)
    (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    SCREENS.append(name+'.png')

def choose(choice,company=''):
    previous=cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
    cdp.js('''(()=>{const f=document.querySelector('[data-global-source]');f.elements.context_company_id.value='''+json.dumps(company)+''';f.elements.source_choice.value='''+json.dumps(choice)+''';f.elements.source_choice.dispatchEvent(new Event('change',{bubbles:true}));f.requestSubmit();return true})()''')
    wait('!!document.querySelector("#premium-shell[data-ready=true]") && document.querySelector("[data-global-source]").dataset.sourceRevision!=='+json.dumps(previous))
    check('source_selected_'+choice+'_'+company,cdp.js('document.querySelector("[data-global-source]").elements.source_choice.value=== '+json.dumps(choice)))

failure=None;stage='initial';original=None
try:
    assert cdp.js('location.pathname!=="/login"'), 'Audit session requires normal user login'
    original=cdp.js('({path:location.pathname+location.search,source:document.querySelector("[data-global-source]")?.elements.source_choice.value,company:document.querySelector("[data-global-source]")?.elements.context_company_id.value})')
    navigate('/dashboard?mode=operational')
    options=cdp.js('({sources:[...document.querySelector("[name=source_choice]").options].map(e=>({value:e.value,label:e.textContent})),companies:[...document.querySelector("[name=context_company_id]").options].map(e=>({value:e.value,label:e.textContent}))})')
    (OUT/'actual-available-scopes.json').write_text(json.dumps(options,indent=2),encoding='utf8')
    for opt in options['sources']:
        for company in options['companies']:
            stage='source '+opt['value']+' company '+company['value']
            choose(opt['value'],company['value']);navigate('/dashboard')
            s=state();s.update({'choiceLabel':opt['label'],'companyLabel':company['label']});MATRIX.append(s)
            check('canonical_'+stage,s['canonical']=='dashboard' and s['contract']=='faros.dashboard.v3.1' and not s['legacy'])
            check('panels_'+stage,all(k in [p['key'] for p in s['panels']] for k in ['kpis','chart','progress','budget','closing','alerts','activity']))
            check('no_overflow_'+stage,not s['overflow'])
            snapshot('actual-'+opt['value'].replace(':','-')+'-company-'+(company['value'] or 'all')+'-1672')
    sap=next(o for o in options['sources'] if o['value'].startswith('sap:'))
    company=next(c for c in options['companies'] if c['value'])
    stage='native period'
    choose(sap['value'],company['value']);navigate('/dashboard')
    cdp.js('document.querySelector("[data-dashboard-period-open]").click();true')
    check('topbar_opens_native_period',cdp.js('document.querySelector("#dashboard-period-details").open && document.activeElement.name==="cutoff"'))
    snapshot('actual-sap-native-period-open',False)
    cdp.js('''(()=>{const f=document.querySelector('[data-dashboard-period-filter]');f.elements.period_start.value='2026-10-01';f.elements.cutoff.value='2026-10-31';f.requestSubmit();return true})()''')
    wait('document.querySelector("[data-dashboard-period-filter] input[name=cutoff]")?.value==="2026-10-31" && !!document.querySelector("#premium-shell[data-ready=true]") && location.search.includes("2026-10-31")')
    actual=state();(OUT/'actual-sap-october-state.json').write_text(json.dumps(actual,indent=2),encoding='utf8')
    check('native_period_updates_main_dashboard',actual['canonical']=='dashboard' and actual['dates']==[{'name':'period_start','value':'2026-10-01'},{'name':'cutoff','value':'2026-10-31'}])
    check('native_period_retains_source',actual['source']==sap['value'] and actual['company']==company['value'])
    snapshot('actual-sap-sma-october-1672')
    target=cdp.js('location.pathname+location.search')
    for mode in ['ar','ap','cash']:
        cdp.js('document.querySelector("[data-live-chart-mode='+mode+']").click();true')
        check('actual_chart_mode_'+mode,cdp.js('document.querySelector("[data-live-chart-mode='+mode+']").getAttribute("aria-pressed")==="true"'))
    cdp.js('document.querySelector("[data-live-toggle]").click();true')
    check('actual_exact_table_opens',cdp.js('!document.querySelector("#live-chart-data").hidden'))
    snapshot('actual-sap-chart-exact-values',False)
    cdp.js('document.querySelector("[data-live-toggle]").click();const s=document.querySelector("[data-live-chart-window]");s.value="3";s.dispatchEvent(new Event("change"));true')
    check('actual_chart_window_select',cdp.js('document.querySelector("[data-live-chart-window]").value==="3"'))
    budget=cdp.js('''(()=>{const e=document.querySelector('[data-live-budget-week]');if(e.disabled||e.options.length<2)return {tested:false};e.selectedIndex=1;e.dispatchEvent(new Event('change'));return {tested:true,index:e.selectedIndex,label:e.selectedOptions[0].textContent}})()''')
    check('actual_budget_week_control',budget.get('tested') and budget.get('index')==1,budget)
    for index,module in enumerate(['bank','ar','ap','working-capital']):
        stage='KPI '+module;navigate(target)
        cdp.js('document.querySelectorAll(".v3-kpis>a")['+str(index)+'].click();true')
        wait('location.pathname==="/workspace/'+module+'" && !!document.querySelector("#premium-shell[data-ready=true]")')
        check('actual_kpi_navigation_'+module,cdp.js('document.querySelector("[data-global-source]").elements.source_choice.value==='+json.dumps(sap['value'])))
    stage='validation feedback';navigate(target)
    cdp.js('''(()=>{const f=document.querySelector('[data-dashboard-period-filter]');f.elements.period_start.value='2026-11-02';f.elements.cutoff.value='2026-11-01';f.requestSubmit();return true})()''')
    wait('!!document.querySelector("#premium-shell[data-ready=true]") && (!!document.querySelector("#dashboard-filter-errors") || location.search.includes("2026-11-02"))')
    time.sleep(.6)
    check('actual_invalid_period_visible',cdp.js('!!document.querySelector("#dashboard-filter-errors[role=alert]")'))
    snapshot('actual-sap-invalid-period',False)
    stage='loading';navigate(target)
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':1200,'downloadThroughput':10000000,'uploadThroughput':10000000})
    cdp.js('document.querySelector("[data-refresh-preview]").click();true')
    wait('!!document.querySelector("#premium-shell[aria-busy=true]")')
    snapshot('actual-sap-loading')
    check('actual_loading_busy_and_refresh_disabled',cdp.js('document.querySelector("[data-refresh-preview]").disabled && !document.querySelector("[data-request-status]").hidden'))
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
    wait('!document.querySelector("#premium-shell[aria-busy=true]")')
    stage='browser local offline fault'
    cdp.call('Network.emulateNetworkConditions',{'offline':True,'latency':0,'downloadThroughput':0,'uploadThroughput':0})
    cdp.js('document.querySelector("[data-refresh-preview]").click();true')
    wait('!!document.querySelector("[data-request-status].error [data-retry-preview]")')
    check('actual_error_retains_dashboard_and_retry',cdp.js('!!document.querySelector("[data-canonical-page=dashboard]") && document.querySelector("[data-request-status]").getAttribute("role")==="alert"'))
    snapshot('actual-sap-network-error')
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
    cdp.js('document.querySelector("[data-retry-preview]").click();true')
    wait('document.querySelector("[data-request-status]").hidden && !!document.querySelector("#premium-shell[data-ready=true]")')
    check('actual_retry_recovers_same_context',state()['source']==sap['value'])
    stage='responsive'
    for width,height in [(1366,768),(390,900)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<760})
        snapshot('actual-sap-'+str(width));check('actual_responsive_no_overflow_'+str(width),not state()['overflow'])
    cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    navigate(target);snapshot('actual-sap-sma-october-final-1672')
except Exception as e:
    failure={'stage':stage,'type':type(e).__name__,'message':str(e)}
finally:
    cdp.call('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
    check('no_javascript_exceptions',not ERRORS,ERRORS)
    check('no_financial_or_sap_mutation_requests',all(m['method'] in ['GET','HEAD'] or m=={'method':'POST','path':'/context/source'} for m in METHODS))
    check('requests_same_local_app_only',all(u.startswith(URL+'/') or u.startswith('data:') for u in REQUESTS))
    result={'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAIL']},'failure':failure,'screenshots':SCREENS,'matrix':MATRIX,'methods':METHODS,'original':original,'browser_left_open':True,'fault_scope':'CDP offline/latency in audit browser only; no backend/SAP change'}
    (OUT/'actual-browser-results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
    print(json.dumps({k:result[k] for k in ['summary','failure','browser_left_open']}))
    if failure or result['summary']['FAIL']:raise SystemExit(1)
