"""Read-only actual captures; preserve the existing authorized audit browser/tab/context."""
import ast,base64,json,tempfile,time,urllib.request,sys
from pathlib import Path
from final_premium_transport import stable_cdp
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/sma-reconciliation/2026-11-18'
REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<transport>','exec'),globals())

class FinancialAuditCDP(CDP):
    def call(self, method, params=None):
        if method != 'Page.navigate':
            return super().call(method, params)
        previous=self.js('performance.timeOrigin')
        result=super().call(method,params)
        if result.get('errorText'):
            raise RuntimeError('Browser navigation failed')
        deadline=time.monotonic()+120
        while time.monotonic()<deadline:
            try:
                if self.js('performance.timeOrigin!=='+repr(previous)+' && document.readyState==="complete"'):
                    return result
            except RuntimeError:
                pass
            time.sleep(.1)
        raise RuntimeError('Actual financial document did not load within120seconds')
meta=json.loads((Path(tempfile.gettempdir())/'faros-dashboard-v3-20261118-active.json').read_text())
profile=Path(meta['profile']).resolve();assert profile.parent==Path(tempfile.gettempdir()).resolve()
port=(profile/'DevToolsActivePort').read_text().splitlines()[0]
page=json.load(urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:'+port+'/json/new?about:blank',method='PUT')))
cdp=FinancialAuditCDP(page['webSocketDebuggerUrl']);cdp.socket.settimeout(120)
for name in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(name)
cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
results=[]
original=None
try:
    cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871/dashboard?mode=operational'})
    for _ in range(400):
        if cdp.js('document.readyState === "complete" && !!document.querySelector("[data-global-source]")'):break
        time.sleep(.1)
    original=cdp.js("""(()=>{const f=document.querySelector('[data-global-source]');return {source:f.elements.source_choice.value,company:f.elements.context_company_id.value}})()""")
    if original['source']!='sap:1':
        cdp.js("""(()=>{const f=document.querySelector('[data-global-source]');f.elements.source_choice.value='sap:1';f.elements.context_company_id.value='1';f.requestSubmit();return true})()""")
        time.sleep(1)
        for _ in range(500):
            if cdp.js('document.readyState === "complete" && document.querySelector("[data-global-source]")?.elements.source_choice.value === "sap:1"'):break
            time.sleep(.1)

    for module in (['ap'] if len(sys.argv)>1 and sys.argv[1]=='ap-supported' else ['bank','ar','ap']):
        t=time.time()
        cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871/workspace/'+module+'?cutoff=2026-10-31&snapshot_id=fa3c6228-42d5-45a1-968b-478916f8c382'+('&currency=IDR&control_account=200.112.101.01' if len(sys.argv)>1 else '')})
        while time.time()-t<115:
            if cdp.js('location.pathname === "/login" && document.readyState === "complete"'):
                raise RuntimeError('Authorized audit session expired; normal user login required, no authentication bypass')
            if cdp.js('location.pathname === "/workspace/'+module+'" && document.readyState==="complete" && document.querySelector("[data-canonical-page]")?.dataset.canonicalPage === "'+module+'" && !!document.querySelector("#premium-shell[data-ready=true]")'):break
            time.sleep(.25)
        data=cdp.js("""(()=>({path:location.pathname,canonical:document.querySelector('[data-canonical-page]')?.dataset.canonicalPage,source:document.querySelector('[data-global-source]')?.elements.source_choice.value,rows:document.querySelectorAll('tbody tr').length,memoryError:document.body.innerText.includes('Snapshot terlalu besar'),fatal:document.body.innerText.includes('Fatal error'),hasForm:!!document.querySelector('form'),error:document.querySelector('.control-feedback.error')?.innerText?.slice(0,180),currency:document.querySelector('[name=currency]')?.value,control:document.querySelector('[name=control_account]')?.value}))()""")
        assert data['source']=='sap:1', 'Actual source must be SAP SMA Testing, never fixture'
        assert data['canonical']==module and not data['memoryError'] and not data['fatal'], 'Actual canonical financial page failed'
        data['module']=module;data['seconds']=round(time.time()-t,2)
        cdp.js("""(()=>{const s=document.createElement('style');s.textContent='tbody td,.v3-avatar,#v3-profile-menu,.ops-details,.v3-profile-name{filter:blur(7px)!important}';document.head.append(s);return true})()""")
        (OUT/(module+('-supported' if len(sys.argv)>1 else '')+'-actual.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
        results.append(data)
    (OUT/('browser-supported-results.json' if len(sys.argv)>1 else 'browser-results.json')).write_text(json.dumps(results,indent=2),encoding='utf8');print(json.dumps(results))
finally:
    if original:
        js="(()=>{const f=document.querySelector('[data-global-source]');if(!f)return false;f.elements.source_choice.value="+json.dumps(original['source'])+";f.elements.context_company_id.value="+json.dumps(original['company'])+";f.requestSubmit();return true})()"
        cdp.js(js)
        time.sleep(1)
        for _ in range(500):
            if cdp.js('document.readyState === "complete" && document.querySelector("[data-global-source]")?.elements.source_choice.value === '+json.dumps(original['source'])):break
            time.sleep(.1)
    cdp.socket.close()
    urllib.request.urlopen('http://127.0.0.1:'+port+'/json/close/'+page['id']).read()
