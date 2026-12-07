"""Read-only authenticated UI audit in user-approved, separate real browser session."""
import ast,base64,json,time,tempfile,urllib.request,urllib.parse
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/final-premium/2026-11-18/real-browser-accepted'
OUT.mkdir(parents=True,exist_ok=True)
REQUESTS=[];ERRORS=[];METHODS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
transport=ast.unparse(ast.Module(body=nodes,type_ignores=[]))
transport=transport.replace("REQUESTS.append(message['params']['request']['url'])","REQUESTS.append(message['params']['request']['url']); METHODS.append({'method': message['params']['request']['method'], 'path': urllib.parse.urlsplit(message['params']['request']['url']).path})")
exec(compile(transport,'<existing-cdp>','exec'),globals())
from final_premium_transport import stable_cdp
CDP=stable_cdp(CDP)

meta=json.loads(Path(tempfile.gettempdir(),'faros-final-premium-real-active.json').read_text())
port=(Path(meta['profile'])/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen('http://127.0.0.1:'+port+'/json'))
cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page' and '127.0.0.1:8871' in p.get('url','')))
cdp.socket.settimeout(45)
for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
cdp.call('Network.setCacheDisabled',{'cacheDisabled':True})
cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
CHECKS=[];RECORDS=[];SCREENS=[];failure=None;original=None;stage=None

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
 cdp.js('(()=>{let s=document.querySelector("#audit-redaction");if(!s){s=document.createElement("style");s.id="audit-redaction";document.head.append(s)}s.textContent="tbody, .canonical-attachment, .canonical-selected-bank, input:not([type=hidden]), textarea, pre, code, .v3-avatar, #v3-profile-menu, #main-content p:not(.control-data-label), #main-content h3, #main-content dd{filter:blur(5px)!important} select:not([name=source_choice]):not([name=context_company_id]){filter:blur(4px)!important} #main-content iframe,#main-content canvas{visibility:hidden!important}";window.scrollTo(0,0);return true})()')
 cdp.js('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(true))))')
 raw=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})
 (OUT/(name+'.png')).write_bytes(base64.b64decode(raw['data']));SCREENS.append(name+'.png')
def describe():
 return cdp.js('(()=>{const p=document.querySelector("[data-canonical-page]");return {page:p?.dataset.canonicalPage??null,contract:p?.dataset.pageContract??null,code:document.querySelector("[data-state-code]")?.dataset.stateCode??null,cards:[...document.querySelectorAll("#main-content .v3-card-heading h2")].map(e=>e.textContent.trim()),kpis:[...document.querySelectorAll(".v3-kpis .v3-kpi h2")].map(e=>e.textContent.trim()),tabs:[...document.querySelectorAll(".control-tabs a")].map(e=>e.textContent.trim()),tables:[...document.querySelectorAll("#main-content table thead")].map(e=>[...e.querySelectorAll("th")].map(t=>t.textContent.trim())),frames:[...document.querySelectorAll(".canonical-bank-grid,.canonical-documents-grid,.canonical-wc-frame,.canonical-inbox-grid,.rc-workspace,[data-management-frame],.v3-middle-grid,.v3-bottom-grid")].map(e=>({class:e.className,children:e.children.length})),overflow:document.documentElement.scrollWidth>innerWidth+1,financeActions:document.querySelectorAll("#main-content form[method=post]").length,legacyMount:!!document.querySelector("[data-dashboard-module],[data-bank-module],[data-statements-module],[data-ar-module],[data-ap-module],[data-wc-module]")}})()')
try:
 navigate('/dashboard')
 if cdp.js('location.pathname==="/login"'):raise RuntimeError('User login required')
 original=cdp.js('({source:document.querySelector("[data-global-source] select[name=source_choice]").value,company:document.querySelector("[data-global-source] select[name=context_company_id]").value})')
 (OUT/'initial-context.json').write_text(json.dumps(original),encoding='utf8')
 choices=cdp.js('[...document.querySelector("[data-global-source] select[name=source_choice]").options].filter(e=>e.value).map(e=>({value:e.value,label:e.textContent.trim()}))')
 modules={'statements':['Email Inbox','Upload Manual','PDF OCR Review','Spreadsheet Mapping','Review & Approval','Riwayat'],'bank':['Matching','Transfer','Selisih & Issue','Bank-to-GL','Laporan'],'ar':['Invoice','Incoming Payment','Credit Memo','Alokasi','Aging & AR-to-GL'],'ap':['Tagihan','Outgoing Payment','Credit Memo','Alokasi','Aging & AP-to-GL'],'working-capital':['Ringkasan','Saldo Cut-off','Budget Mingguan','Rencana AR','Rencana AP','Forecast','Funding Holding','Budget vs Actual','Laporan'],'sap':['Data Source','Test Koneksi','Sync Periode','Riwayat'],'administration':['Roles','Pengguna','Menu Permissions','Action Permissions','Company Access','Approval Matrix','Audit Trail']}
 paths=[('dashboard',0,'/dashboard')]
 for m,tabs in modules.items():paths.extend((m,i,'/workspace/'+m+'?'+urllib.parse.urlencode({'tab':tab})) for i,tab in enumerate(tabs))
 paths.extend(('reports',i,'/reports?kind='+kind) for i,kind in enumerate(['bank','ar','ap','working_capital','consolidated','audit_closing']))
 paths.extend(('management-report',i,'/dashboard?'+urllib.parse.urlencode({'details':1,'tab':tab})) for i,tab in enumerate(['Ringkasan','Bank','AR','AP','Exceptions','SLA','Closing Readiness','Riwayat']))
 for choice in choices:
  choose(choice['value'])
  for module,index,path in paths:
   stage={'source':choice['value'],'module':module,'tab_index':index,'path':path}
   navigate(path);desc=describe();name=('source-'+choice['value'].replace(':','-')+'-'+module+'-'+str(index))
   check(name+'_canonical',desc['page']==module and not desc['legacyMount'])
   check(name+'_overflow',not desc['overflow'])
   RECORDS.append({'source':choice,'module':module,'tab_index':index,'path':path,'descriptor':desc,'screenshot':name+'.png'})
   snapshot(name)
  (OUT/'progress.json').write_text(json.dumps({'sources_completed':choice,'records':len(RECORDS)}),encoding='utf8')
 baseline={(r['module'],r['tab_index']):r['descriptor'] for r in RECORDS if r['source']['value']=='preview'}
 for record in RECORDS:
  if record['source']['value']=='preview':continue
  expected=baseline[(record['module'],record['tab_index'])]
  for field in ['kpis','tabs','tables','frames','contract','cards']:
   check(record['source']['value']+'_'+record['module']+'_'+str(record['tab_index'])+'_'+field+'_matches_fixture',record['descriptor'][field]==expected[field])

except Exception as e:failure={'type':type(e).__name__,'message':str(e)[:180],'stage':stage}
finally:
 restored=False
 if original:
  try:navigate('/dashboard');choose(original['source'],original['company']);restored=True
  except Exception:pass
 check('no_financial_post',not any(x['method'] not in ['GET','HEAD'] and x['path']!='/context/source' for x in METHODS))
 check('no_javascript_errors',not ERRORS)
 check('no_provider_sync_or_financial_action',not any('/sync' in u or '/approve' in u or '/reconcile' in u for u in REQUESTS))
 result={'scope':'Actual registered sources, existing authenticated user in separate approved audit browser; private contents masked; read-only UI navigation','checks':CHECKS,'summary':{s:sum(x['status']==s for x in CHECKS) for s in ['PASS','FAILED']},'records':RECORDS,'screenshots':SCREENS,'failure':failure,'initial_context_restored':restored,'request_methods_paths':METHODS,'credentials_recorded':False,'financial_mutations':False,'actual_browser_left_open_for_user':True}
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
 print(json.dumps({'summary':result['summary'],'records':len(RECORDS),'failure':failure,'initial_context_restored':restored}))
 if failure or result['summary']['FAILED']:raise SystemExit(1)
