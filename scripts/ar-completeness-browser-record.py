"""Read-only CDP evidence from this task's already authenticated, private Chrome session."""
import ast,base64,json,sys,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ar-completeness/2026-11-22'
REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<owned-browser-transport>','exec'),globals())
profiles=sorted(Path(tempfile.gettempdir()).glob('faros-ar-completeness-*'),key=lambda p:p.stat().st_mtime,reverse=True)
profile=next(p for p in profiles if (p/'DevToolsActivePort').is_file())
port=(profile/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
target=next(p for p in pages if p['type']=='page' and p.get('url','').startswith('http://127.0.0.1:8871/workspace/ar'))
cdp=CDP(target['webSocketDebuggerUrl'])
if '--controls' in sys.argv:
 result={'at_utc':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'viewports':[],'financial_forms_submitted':False}
 for width,height in [(1672,941),(390,844)]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.4)
  metrics=cdp.js('''(()=>{document.querySelector('#ar-period-tools').open=true;const panel=document.querySelector('[data-ar-source-coverage]');panel.open=true;scrollTo(0,0);const p=document.querySelector('#ar-period-tools').getBoundingClientRect();const form=panel.querySelector('form');return {width:innerWidth,overflow:document.documentElement.scrollWidth>innerWidth,left:p.left,right:p.right,panel_fits:p.left>=0&&p.right<=innerWidth,refresh_enabled:form.querySelector('button').disabled===false,csrf_present:!!form.querySelector('[name=_token]')?.value,revision_present:!!form.querySelector('[name=_source_revision]')?.value,cutoff:form.querySelector('[name=cutoff]').value}})()''')
  result['viewports'].append(metrics)
  (OUT/'browser'/'controls'/f'final-controls-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 result['status']='PASS' if all(not r['overflow'] and r['panel_fits'] and r['refresh_enabled'] and r['csrf_present'] and r['revision_present'] and r['cutoff']=='2026-11-18' for r in result['viewports']) else 'FAIL'
 (OUT/'controls-browser-checks.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps(result));sys.exit(0 if result['status']=='PASS' else 1)
checks=cdp.js('window.arHttpDone===true?window.arHttpChecks:null')
if not checks or len(checks)!=8:raise RuntimeError('Actual HTTP checks not complete')
result={'at_utc':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'http':checks,'viewports':[],'actual_financial_forms_submitted':False}
for width,height in [(1672,941),(1280,900),(1024,800),(768,1024),(390,844)]:
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.5)
 metrics=cdp.js('''(()=>{const box=s=>document.querySelector(s)?.getBoundingClientRect();const k=[...document.querySelectorAll('.ar-kpi')];const last=Math.max(...k.map(e=>e.getBoundingClientRect().bottom));return {width:innerWidth,height:innerHeight,page_overflow:document.documentElement.scrollWidth>innerWidth,summary_below_kpis:box('.ar-summary-row').top>=last,header_below_topbar:box('.ar-heading').top>=box('.v3-topbar').bottom-1,kpi_values_fit:k.every(e=>e.querySelector('strong').scrollWidth<=e.querySelector('strong').clientWidth),kpi_children_fit:k.every(e=>Math.max(...[...e.querySelectorAll('h2,strong,small')].map(n=>n.getBoundingClientRect().bottom))<=e.getBoundingClientRect().bottom+1),source_tools:document.querySelectorAll('.ar-source-tools').length,refresh_enabled:document.querySelector('[data-ar-source-coverage] button')?.disabled===false,aging_cards:document.querySelectorAll('.ar-aging-summary>a').length,pending:!!document.querySelector('[data-ar-analysis-pending]')}})()''')
 result['viewports'].append(metrics)
 (OUT/'browser'/f'final-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
result['http_pass']=all(r['status']==200 and r['total']==r['expected'] and r['workspace'] and not r['error'] for r in checks)
result['visual_pass']=all(not r['page_overflow'] and r['summary_below_kpis'] and r['header_below_topbar'] and r['kpi_values_fit'] and r['kpi_children_fit'] and r['source_tools']==1 and r['aging_cards']==5 for r in result['viewports'])
result['status']='PASS' if result['http_pass'] and result['visual_pass'] else 'FAIL'
(OUT/'browser-checks.json').write_text(json.dumps(result,indent=2),encoding='utf8')
print(json.dumps(result));sys.exit(0 if result['status']=='PASS' else 1)
