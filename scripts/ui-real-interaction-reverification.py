"""Read-only authenticated UI audit in user-approved, separate real browser session."""
import ast,base64,json,time,tempfile,urllib.request,urllib.parse
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ui-reverification/2026-11-18/real-browser'
OUT.mkdir(parents=True,exist_ok=True)
REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<existing-cdp>','exec'),globals())
meta=json.loads(Path(tempfile.gettempdir(),'faros-real-ui-audit-active.json').read_text())
port=(Path(meta['profile'])/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen('http://127.0.0.1:'+port+'/json'))
cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page' and '127.0.0.1:8871' in p.get('url','')))
for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
cdp.call('Network.setCacheDisabled',{'cacheDisabled':True})
cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
CHECKS=[];RECORDS=[];SCREENS=[];failure=None;original=None

def check(name,ok):CHECKS.append({'name':name,'status':'PASS' if ok else 'FAILED'})
def wait(exp):
 for _ in range(800):
  if cdp.js(exp):return
  time.sleep(.025)
 raise RuntimeError('Page readiness timeout')
def navigate(path):
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871'+path})
 wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
def choose(value,company=None):
 prior=cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps(value)+';f.elements.source_choice.dispatchEvent(new Event("change",{bubbles:true}));'+('f.elements.context_company_id.value='+json.dumps(company)+';' if company is not None else '')+'f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.dataset.sourceRevision!=='+json.dumps(prior)+' && document.querySelector("#premium-shell")?.dataset.ready==="true"')
def snapshot(name):
 # Only local DOM presentation is masked. No form submits or finance records change.
 cdp.js('(()=>{let s=document.querySelector("#audit-redaction");if(!s){s=document.createElement("style");s.id="audit-redaction";document.head.append(s)}s.textContent="tbody, input:not([type=hidden]), textarea, pre, code, .v3-avatar, #v3-profile-menu, #main-content p:not(.control-data-label), #main-content h3, #main-content dd{filter:blur(5px)!important} select:not([name=source_choice]):not([name=context_company_id]){filter:blur(4px)!important} #main-content iframe,#main-content canvas{visibility:hidden!important}";window.scrollTo(0,0);return true})()')
 cdp.js('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(true))))')
 raw=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})
 (OUT/(name+'.png')).write_bytes(base64.b64decode(raw['data']));SCREENS.append(name+'.png')
def describe():
 return cdp.js('(()=>{const p=document.querySelector("[data-canonical-page]");return {page:p?.dataset.canonicalPage??null,contract:p?.dataset.pageContract??null,code:document.querySelector("[data-state-code]")?.dataset.stateCode??null,cards:[...document.querySelectorAll("#main-content .v3-card-heading h2")].map(e=>e.textContent.trim()),kpis:[...document.querySelectorAll(".v3-kpis .v3-kpi h2")].map(e=>e.textContent.trim()),tabs:[...document.querySelectorAll(".control-tabs a")].map(e=>e.textContent.trim()),tables:[...document.querySelectorAll("#main-content table thead")].map(e=>[...e.querySelectorAll("th")].map(t=>t.textContent.trim())),frames:[...document.querySelectorAll(".canonical-bank-grid,.canonical-documents-grid,.canonical-wc-frame,.canonical-inbox-grid,.rc-workspace,[data-management-frame],.v3-middle-grid,.v3-bottom-grid")].map(e=>({class:e.className,children:e.children.length})),overflow:document.documentElement.scrollWidth>innerWidth+1,financeActions:document.querySelectorAll("#main-content form[method=post]").length,legacyMount:!!document.querySelector("[data-dashboard-module],[data-bank-module],[data-statements-module],[data-ar-module],[data-ap-module],[data-wc-module]")}})()')
# Log request method + path only; never headers, cookies, request bodies or values.
METHODS=[]
helper=(ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8')
node=next(n for n in ast.parse(helper).body if isinstance(n,ast.ClassDef) and n.name=='CDP')
code=ast.get_source_segment(helper,node).replace("REQUESTS.append(message['params']['request']['url'])", "REQUESTS.append(message['params']['request']['url']); METHODS.append({'method':message['params']['request']['method'],'path':urllib.parse.urlsplit(message['params']['request']['url']).path})")
exec(code,globals());cdp.call=CDP.call.__get__(cdp)
OUT=ROOT/'docs/evidence/ui-reverification/2026-11-18/interaction-browser';OUT.mkdir(parents=True,exist_ok=True)
try:
 navigate('/dashboard')
 original=cdp.js('({source:document.querySelector("[data-global-source] select[name=source_choice]").value,company:document.querySelector("[data-global-source] select[name=context_company_id]").value})')
 choices=cdp.js('[...document.querySelector("[data-global-source] select[name=source_choice]").options].filter(o=>o.value).map(o=>o.value)')
 for choice in choices:
  choose(choice);navigate('/dashboard')
  wait('!!document.querySelector("[data-live-dashboard][data-mounted=true]")')
  cdp.js('document.querySelector("[data-live-chart-mode=ar]").click();true')
  check(choice+'_chart_ar',cdp.js('document.querySelector("[data-live-chart-mode=ar]").getAttribute("aria-pressed")==="true"'))
  cdp.js('document.querySelector("[data-live-chart-mode=ap]").click();document.querySelector("[data-live-chart-window]").value="3";document.querySelector("[data-live-chart-window]").dispatchEvent(new Event("change"));true')
  check(choice+'_chart_ap_window',cdp.js('document.querySelector("[data-live-chart-mode=ap]").getAttribute("aria-pressed")==="true" && !/NaN|Infinity/.test(document.querySelector("[data-live-chart] svg").outerHTML)'))
  cdp.js('document.querySelector("[data-live-toggle]").click();true')
  check(choice+'_exact_value_table',cdp.js('!document.querySelector("#live-chart-data").hidden'))
  navigate('/workspace/bank?tab=Matching')
  before=cdp.js('document.querySelector("[data-allocation-rows]").children.length')
  cdp.js('document.querySelector("[data-add-allocation]").click();true')
  check(choice+'_allocation_add_row',cdp.js('document.querySelector("[data-allocation-rows]").children.length')==before+1)
  check(choice+'_allocation_unique_names',cdp.js('(()=>{const n=[...document.querySelectorAll("[data-allocation-rows] [name]")].map(e=>e.name);return n.length===new Set(n).size})()'))
  snapshot('allocation-'+choice.replace(':','-'))
  cdp.js('document.querySelector("[data-bank-allocation-form]").scrollIntoView({block:"center"});true')
  cdp.js('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(true))))')
  name='allocation-controls-'+choice.replace(':','-')+'.png'
  raw=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False});(OUT/name).write_bytes(base64.b64decode(raw['data']));SCREENS.append(name)
  cdp.js('document.querySelector("[data-allocation-rows]").lastElementChild.remove();true')
  check(choice+'_allocation_reset_without_save',cdp.js('document.querySelector("[data-allocation-rows]").children.length')==before)
  navigate('/workspace/statements?tab=Upload%20Manual')
  check(choice+'_bank_master_canonical',cdp.js('!!document.querySelector("[data-canonical-page=bank-master]")'))
  check(choice+'_bank_master_columns',cdp.js('[...document.querySelectorAll("[data-canonical-page=bank-master] thead th")].map(e=>e.textContent.trim()).join("|")==="Company|Bank / Rekening|Mata Uang|Environment"'))
  snapshot('bank-master-'+choice.replace(':','-'))

except Exception as e:failure={'type':type(e).__name__,'message':str(e)[:180]}
finally:
 restored=False
 if original:
  try:navigate('/dashboard');choose(original['source'],original['company']);restored=True
  except Exception:pass
 invalid=[m for m in METHODS if m['method'] not in ['GET','HEAD','OPTIONS'] and m['path']!='/context/source']
 check('no_financial_posts',not invalid);check('no_javascript_errors',not ERRORS)
 result={'checks':CHECKS,'summary':{s:sum(c['status']==s for c in CHECKS) for s in ['PASS','FAILED']},'failure':failure,'screenshots':SCREENS,'requests_method_path_only':METHODS,'financial_posts':invalid,'initial_context_restored':restored,'note':'Only source selection POSTs; charts and allocation-row edits are client-only and never saved.'}
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'summary':result['summary'],'failure':failure,'restored':restored}))
 if failure or result['summary']['FAILED']:raise SystemExit(1)
