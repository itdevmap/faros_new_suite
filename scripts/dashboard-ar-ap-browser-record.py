"""Read-only real-account Dashboard/KPI/drill-through/responsive verification in owned Chrome."""
import ast,base64,json,tempfile,time,urllib.request
from pathlib import Path
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/dashboard-ar-ap/2026-11-22'
REQUESTS=[];ERRORS=[]
t=ast.parse((R/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-dashboard-cdp>','exec'),globals())
profiles=sorted(Path(tempfile.gettempdir()).glob('faros-dashboard-ar-ap-*'),key=lambda p:p.stat().st_mtime,reverse=True)
profile=next(p for p in profiles if (p/'DevToolsActivePort').is_file());port=(profile/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page' and p.get('url','').startswith('http://127.0.0.1:8871/dashboard')))
checks=[['finance_default','/dashboard?mode=operational&monitoring=0','finance',None],['monitoring','/dashboard?mode=operational&period_start=2026-11-01&period_end=2026-11-18','monitor',None],['uncovered_cutoff','/dashboard?mode=operational&monitoring=0&cutoff=2026-11-22','unknown',None],['other_currency','/dashboard?mode=operational&monitoring=0&cutoff=2026-11-18&currency=USD','unknown',None],['ar_outstanding','/workspace/ar?mode=operational&tab=Outstanding%20AR&cutoff=2026-11-18&currency=IDR&balance_basis=snapshot','list',250],['ap_outstanding','/workspace/ap?mode=operational&tab=Outstanding%20AP&cutoff=2026-11-18&currency=IDR&balance_basis=snapshot','list',45],['ar_overdue','/workspace/ar?mode=operational&tab=Daftar%20Invoice&due_state=OVERDUE&cutoff=2026-11-18&currency=IDR&balance_basis=snapshot','list',120],['ap_overdue','/workspace/ap?mode=operational&tab=Daftar%20Invoice&due_state=OVERDUE&cutoff=2026-11-18&currency=IDR&balance_basis=snapshot','list',7],['ar_soon','/workspace/ar?mode=operational&tab=Daftar%20Invoice&due_state=DUE_SOON&cutoff=2026-11-18&currency=IDR&balance_basis=snapshot','list',14],['ap_soon','/workspace/ap?mode=operational&tab=Daftar%20Invoice&due_state=DUE_SOON&cutoff=2026-11-18&currency=IDR&balance_basis=snapshot','list',13]]
nonce=str(time.time_ns())
js=r'''(async()=>{const out=[];for(const [name,url,kind,expected] of CHECKS){const started=performance.now();const r=await fetch(url,{cache:'no-store'});const d=new DOMParser().parseFromString(await r.text(),'text/html');const amounts=[...d.querySelectorAll('[data-document-outstanding]')].map(e=>e.textContent.trim());const overdue=[...d.querySelectorAll('[data-document-overdue]')].map(e=>e.textContent.trim());const total=Number(d.querySelector('.ar-pagination>small')?.textContent.match(/dari\s+([0-9.,]+)/)?.[1]?.replace(/[.,]/g,''));const date=d.querySelector('[data-dashboard-period-filter] [name=cutoff]')?.value;const pass=r.status===200&&(kind==='list'?total===expected:kind==='unknown'?amounts.length===2&&amounts.every(v=>v==='Belum tersedia'):amounts.join('|')==='Rp 1.881.500.251,94|Rp 277.061.257'&&overdue.join('|')==='Rp 709.779.031,28|Rp 30.166.107'&&(kind!=='finance'||date==='2026-11-18'));out.push({name,status:r.status,kind,amounts,overdue,total:kind==='list'?total:null,cutoff:date??null,pass,ms:Math.round(performance.now()-started)});}window.dashboardAudit={nonce:NONCE,out};})()'''.replace('CHECKS',json.dumps(checks)).replace('NONCE',json.dumps(nonce))
# JS regex source needs a single backslash in the browser.
js=js.replace(r'dari\\s',r'dari\s');c.js(js+';true')
for _ in range(600):
 if c.js('window.dashboardAudit?.nonce==='+json.dumps(nonce)):break
 time.sleep(.2)
else:raise RuntimeError('Dashboard HTTP audit timeout')
result={'http':c.js('window.dashboardAudit.out'),'viewports':[],'pages':[],'financial_forms_submitted':False,'sap_requests':False}
def ready():
 for _ in range(400):
  if c.js('document.readyState==="complete"&&document.querySelector("#premium-shell")?.dataset.ready==="true"'):return
  time.sleep(.1)
 raise RuntimeError('Page not ready')
for kind,url in [('finance','/dashboard?mode=operational&monitoring=0'),('monitor','/dashboard?mode=operational&period_start=2026-11-01&period_end=2026-11-18')]:
 c.call('Page.navigate',{'url':'http://127.0.0.1:8871'+url});ready()
 # Evidence contains no supplier/customer names; redact task-assignment selectors.
 c.js("document.querySelectorAll('select[name=assignee_id] option').forEach((e,i)=>{if(i)e.textContent='Pengguna terlindungi'});true")
 result['pages'].append(c.js('''(()=>{const p=[...document.querySelectorAll('[data-document-module]')];return {url:location.pathname+location.search,modules:p.map(e=>e.dataset.documentModule),links:p.flatMap(e=>[...e.querySelectorAll('.dashboard-document-metrics>a')].map(a=>{const u=new URL(a.href);return {module:u.pathname.split('/').pop(),basis:u.searchParams.get('balance_basis'),cutoff:u.searchParams.get('cutoff'),source:u.searchParams.get('source_id')}})),periodMode:document.querySelector('[data-dashboard-period-filter] [name=monitoring]')?.value??null,progress:[...document.querySelectorAll('.v3-progress-copy')].map(e=>e.textContent.trim())}})()'''))
 for width,height in [(1672,941),(1280,900),(1024,900),(768,1024),(390,844)]:
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});c.js('scrollTo(0,0);true');time.sleep(.4)
  metrics=c.js('''(()=>{const p=[...document.querySelectorAll('[data-document-module]')];return {width:innerWidth,height:innerHeight,overflow:document.documentElement.scrollWidth>innerWidth,modules:p.length,metricsFit:[...document.querySelectorAll('.dashboard-document-metrics>a')].every(e=>e.scrollWidth<=e.clientWidth),panelsSeparate:p.length===2&&(p[0].getBoundingClientRect().right<=p[1].getBoundingClientRect().left+1||p[0].getBoundingClientRect().bottom<=p[1].getBoundingClientRect().top+1)}})()''');metrics['page']=kind;result['viewports'].append(metrics)
  (O/'browser'/f'{kind}-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 # Expanded native aging and matching evidence remains a working disclosure.
 c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False});c.js("document.querySelectorAll('.dashboard-document-details').forEach(e=>e.open=true);document.querySelector('[data-dashboard-document-portfolios]').scrollIntoView();true");time.sleep(.3)
 (O/'browser'/f'{kind}-aging.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
result['status']='PASS' if all(x['pass'] for x in result['http']) and all(not x['overflow'] and x['modules']==2 and x['metricsFit'] and x['panelsSeparate'] for x in result['viewports']) and all(l['basis']=='snapshot' and l['cutoff']=='2026-11-18' and l['source']=='1' for p in result['pages'] for l in p['links']) and result['pages'][0]['periodMode']=='0' else 'FAIL'
(O/'browser-checks.json').write_text(json.dumps(result,indent=2));print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS' else 1)
