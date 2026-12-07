"""Read-only UI/HTTP audit on this task's own authenticated isolated Chrome."""
import ast,base64,json,tempfile,time,urllib.request
from pathlib import Path
R=Path(__file__).resolve().parent.parent
O=R/'docs/evidence/ap-outstanding/2026-11-22'
REQUESTS=[];ERRORS=[]
t=ast.parse((R/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-ap-cdp>','exec'),globals())
profiles=sorted(Path(tempfile.gettempdir()).glob('faros-ap-outstanding-*'),key=lambda p:p.stat().st_mtime,reverse=True)
profile=next(p for p in profiles if (p/'DevToolsActivePort').is_file())
port=(profile/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
page=next(p for p in pages if p['type']=='page' and p.get('url','').startswith('http://127.0.0.1:8871/workspace/ap'))
c=CDP(page['webSocketDebuggerUrl'])
checks=[['overdue',{'tab':'Daftar Invoice','due_state':'OVERDUE'},7],['soon',{'tab':'Daftar Invoice','due_state':'DUE_SOON'},13],['future',{'tab':'Daftar Invoice','due_state':'NOT_YET_DUE'},37],['today',{'tab':'Daftar Invoice','due_state':'DUE_TODAY'},1],['old_aging',{'tab':'AP Aging','aging_bucket':'90_plus'},0],['outstanding',{'tab':'Outstanding AP'},45],['payments',{'tab':'Outgoing Payments'},294],['unverified',{'tab':'Outgoing Payments','payment_state':'PENDING_VERIFICATION'},146],['matched',{'tab':'Daftar Invoice','matching_status':'MATCHED'},159],['system_wait',{'tab':'Daftar Invoice','matching_status':'WAITING_SOURCE'},155],['all_invoices',{'tab':'Daftar Invoice'},328],['historical',{'tab':'Daftar Invoice','balance_basis':'cutoff'},328]]
tabs=['Dashboard AP','Outstanding AP','AP Aging','Matching Workspace']
js=r'''(async()=>{const checks=CHECKS;const out=[];for(const [name,filter,expected] of checks){const q=new URLSearchParams({mode:'operational',cutoff:'2026-11-18',currency:'IDR',balance_basis:'snapshot',...filter});const before=performance.now();const r=await fetch('/workspace/ap?'+q,{cache:'no-store'});const html=await r.text();const d=new DOMParser().parseFromString(html,'text/html');const text=d.querySelector('.ar-pagination>small')?.textContent??'';const total=Number(text.match(/dari\s+([0-9.,]+)/)?.[1]?.replace(/[.,]/g,''));out.push({name,status:r.status,total,expected,workspace:!!d.querySelector('[data-ap-workspace]'),ms:Math.round(performance.now()-before),error:!!d.querySelector('.control-feedback.error')});}for(const tab of TABS){const r=await fetch('/workspace/ap?'+new URLSearchParams({mode:'operational',cutoff:'2026-11-18',currency:'IDR',tab}),{cache:'no-store'});const text=await r.text();const d=new DOMParser().parseFromString(text,'text/html');out.push({name:'tab:'+tab,status:r.status,canonical:!!d.querySelector('[data-canonical-page="ap"]'),workspace:!!d.querySelector('[data-ap-workspace]'),holding:tab==='Pembayaran Holding'?text.includes('Pembayaran Holding'):null,error:!!d.querySelector('.control-feedback.error')});}window.apReadChecks=out;window.apReadDone=true;})()'''.replace('CHECKS',json.dumps(checks)).replace('TABS',json.dumps(tabs))
nonce=str(time.time_ns())
js=js.replace('(async()=>{', '(async()=>{const nonce='+json.dumps(nonce)+';')
js=js.replace('window.apReadDone=true;', 'window.apReadDone=true;window.apReadCompletedNonce=nonce;')
c.js(js+';true')
for _ in range(600):
 if c.js('window.apReadCompletedNonce==='+json.dumps(nonce)):break
 time.sleep(.2)
else:raise RuntimeError('Read-only HTTP audit timeout')
result={'at_utc':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'http':c.js('window.apReadChecks'),'viewports':[],'controls':[],'financial_forms_submitted':False,'sap_sync_in_browser':False}
for width,height in [(1672,941),(1280,900),(1024,900),(768,1024),(390,844)]:
 c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.5)
 metrics=c.js('''(()=>{const b=s=>document.querySelector(s)?.getBoundingClientRect();const cards=[...document.querySelectorAll('.ar-kpi')];return {width:innerWidth,height:innerHeight,page_overflow:document.documentElement.scrollWidth>innerWidth,summary_below_kpis:b('.ar-summary-row').top>=Math.max(...cards.map(e=>e.getBoundingClientRect().bottom)),header_below_topbar:b('.ar-heading').top>=b('.v3-topbar').bottom-1,kpi_values_fit:cards.every(e=>e.querySelector('strong').scrollWidth<=e.querySelector('strong').clientWidth),kpi_children_fit:cards.every(e=>Math.max(...[...e.querySelectorAll('h2,strong,small')].map(n=>n.getBoundingClientRect().bottom))<=e.getBoundingClientRect().bottom+1),source_tools:document.querySelectorAll('.ar-source-tools').length,aging_cards:document.querySelectorAll('.ar-aging-summary>a').length,top_supplier_count:document.querySelectorAll('.ar-top-customer').length,top_supplier_fit:[...document.querySelectorAll('.ar-top-customer')].every(e=>e.scrollWidth<=e.clientWidth),pending:!!document.querySelector('[data-ar-analysis-pending]')}})()''')
 result['viewports'].append(metrics);(O/'browser'/f'final-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
for width,height in [(1672,941),(390,844)]:
 c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
 result['controls'].append(c.js('''(()=>{const t=document.querySelector('#ar-period-tools');t.open=true;document.querySelector('[data-ar-source-coverage]').open=true;scrollTo(0,0);const b=t.getBoundingClientRect();const f=document.querySelector('[data-ar-source-coverage] form');return {width:innerWidth,fits:b.left>=0&&b.right<=innerWidth,page_overflow:document.documentElement.scrollWidth>innerWidth,enabled:!f.querySelector('button').disabled,csrf:!!f.querySelector('[name=_token]')?.value,revision:!!f.querySelector('[name=_source_revision]')?.value,ap_refresh:f.action.includes('/documents/ap/source-refresh/'),cutoff:f.querySelector('[name=cutoff]').value}})()'''))
 (O/'browser'/f'controls-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']));c.js("document.querySelector('#ar-period-tools').open=false;true")
result['kpis']=c.js("[...document.querySelectorAll('.ar-kpi')].slice(0,3).map(e=>({title:e.querySelector('h2').textContent,value:e.querySelector('strong').textContent,note:e.querySelector('small').textContent}))")
result['kpi_pass']=result['kpis'][0]['value']=='Rp 277.061.257' and result['kpis'][2]['value']=='Rp 30.166.107' and '0 saldo belum tersedia' in result['kpis'][0]['note']
result['http_pass']=all(x['status']==200 and not x['error'] and (x.get('total')==x.get('expected') and x['workspace'] if 'total' in x else x['canonical'] and (x['holding'] if x['holding'] is not None else x['workspace'])) for x in result['http'])
result['visual_pass']=all(not x['page_overflow'] and x['summary_below_kpis'] and x['header_below_topbar'] and x['kpi_values_fit'] and x['kpi_children_fit'] and x['source_tools']==1 and x['aging_cards']==5 and x['top_supplier_fit'] for x in result['viewports'])
result['controls_pass']=all(x['fits'] and not x['page_overflow'] and x['enabled'] and x['csrf'] and x['revision'] and x['ap_refresh'] and x['cutoff']=='2026-11-18' for x in result['controls'])
result['status']='PASS' if result['http_pass'] and result['visual_pass'] and result['controls_pass'] and result['kpi_pass'] else 'FAIL'
(O/'browser-checks.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS' else 1)
