"""Own browser session: native GET period form and session-only source selection."""
import ast,json,tempfile,time,urllib.request
from pathlib import Path
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/dashboard-ar-ap/2026-11-22'
REQUESTS=[];ERRORS=[]
t=ast.parse((R/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-dashboard-controls>','exec'),globals())
p=next(p for p in sorted(Path(tempfile.gettempdir()).glob('faros-dashboard-ar-ap-*'),key=lambda p:p.stat().st_mtime,reverse=True) if (p/'DevToolsActivePort').exists());port=(p/'DevToolsActivePort').read_text().splitlines()[0];pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(x['webSocketDebuggerUrl'] for x in pages if x['type']=='page' and x.get('url','').startswith('http://127.0.0.1:8871/dashboard')))
def wait(expr):
 for _ in range(500):
  if c.js(expr):return
  time.sleep(.1)
 raise RuntimeError('Control readiness timeout')
ready='document.readyState==="complete"&&document.querySelector("#premium-shell")?.dataset.ready==="true"'
def nav():
 c.call('Page.navigate',{'url':'http://127.0.0.1:8871/dashboard?mode=operational&monitoring=0'});wait(ready)
nav();c.js("document.querySelector('[data-dashboard-period-filter] [name=cutoff]').value='2026-11-22';document.querySelector('[data-dashboard-period-filter]').requestSubmit();true")
wait('location.search.includes("cutoff=2026-11-22")&&'+ready)
out={'checks':[],'financial_forms_submitted':False,'native_get_period_form':True}
out['checks'].append(c.js('''(()=>{const v=[...document.querySelectorAll('[data-document-outstanding]')].map(e=>e.textContent.trim());return {name:'native_period_submit',pass:new URL(location.href).searchParams.get('monitoring')==='0'&&document.querySelector('[data-canonical-page="dashboard"]')!==null&&v.length===2&&v.every(x=>x==='Belum tersedia')}})()'''))
for choice in ['faros:Testing','sap:1']:
 nonce=str(time.time_ns());c.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:"+json.dumps(choice)+",context_company_id:'1'})}).then(r=>window.dashboardSourceControl={nonce:"+json.dumps(nonce)+",ok:r.ok});true");wait('window.dashboardSourceControl?.nonce==='+json.dumps(nonce));nav()
 check=c.js('''(()=>{const v=[...document.querySelectorAll('[data-document-outstanding]')].map(e=>e.textContent.trim());return {amounts:v,cutoff:document.querySelector('[data-dashboard-period-filter] [name=cutoff]')?.value,pass:v.join('|')==='Rp 1.881.500.251,94|Rp 277.061.257'&&document.querySelector('[data-dashboard-period-filter] [name=cutoff]')?.value==='2026-11-18'}})()''');check['name']='source:'+choice;out['checks'].append(check)
nonce=str(time.time_ns());c.js("fetch('/dashboard?mode=operational&monitoring=0&environment=Production').then(r=>window.dashboardSourceMismatch={nonce:"+json.dumps(nonce)+",status:r.status});true");wait('window.dashboardSourceMismatch?.nonce==='+json.dumps(nonce));status=c.js('window.dashboardSourceMismatch.status');out['checks'].append({'name':'foreign_environment_rejected','status':status,'pass':status==409})
out['status']='PASS' if all(x['pass'] for x in out['checks']) else 'FAIL';(O/'browser-controls.json').write_text(json.dumps(out,indent=2));print(json.dumps(out));raise SystemExit(0 if out['status']=='PASS' else 1)
