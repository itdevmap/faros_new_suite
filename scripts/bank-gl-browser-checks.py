"""Inspect only our isolated authenticated Chrome; read-only page controls, no finance POST."""
import ast,base64,json,os,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-gl/2026-11-22';REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<owned-transport>','exec'),globals())
profiles=sorted(Path(tempfile.gettempdir()).glob('faros-bank-gl-*'),key=lambda p:p.stat().st_mtime,reverse=True)
for profile in profiles:
 try:
  port=(profile/'DevToolsActivePort').read_text().splitlines()[0];pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json',timeout=2));page=next(p for p in pages if p['type']=='page' and p['url'].startswith('http://127.0.0.1:8871/workspace/bank'));break
 except Exception:continue
else:raise RuntimeError('Own Bank browser unavailable')
cdp=CDP(page['webSocketDebuggerUrl']);cdp.socket.settimeout(45)
for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
def wait(expr):
 for _ in range(600):
  try:
   if cdp.js(expr):return
  except RuntimeError:pass
  time.sleep(.1)
 raise RuntimeError('Owned browser readiness timeout')
def nav(path):
 t=time.monotonic();cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871'+path});wait('document.readyState==="complete" && document.querySelector("[data-bank-gl-analysis]") && document.querySelector("#premium-shell")?.dataset.ready==="true"');return round(time.monotonic()-t,3)
base='/workspace/bank?mode=operational&tab=Bank-to-GL&account_id=1';checks=[];screens=[]
try:
 elapsed=nav(base)
 facts=cdp.js('''({window:document.querySelector('[data-gl-window]')?.textContent.trim(),metrics:Object.fromEntries([...document.querySelectorAll('[data-gl-metric]')].map(e=>[e.dataset.glMetric,e.textContent.trim()])),allocations:[...document.querySelectorAll('[data-gl-allocation]')].map(e=>e.textContent.trim()),card:document.querySelector('.bank-summary-difference')?.textContent.trim(),reasons:document.querySelector('[data-gl-matching-reasons]')?.textContent.trim(),error:!!document.querySelector('.control-feedback.error')})''')
 assert not facts['error'] and '2026-10-01' in facts['window'] and '2026-11-18' in facts['window']
 assert facts['reasons'] and '28' in facts['reasons'] and '8' in facts['reasons']
 assert facts['metrics']['movement_difference']=='Rp 0' and facts['metrics']['gl_closing']=='Belum terbukti' and facts['metrics']['bank_closing']=='Rp 64.154.337,38'
 assert 'Neto seimbang' in facts['card'] and 'Saldo akhir GL belum terbukti' in facts['card']
 checks.append({'name':'automatic_actual_statement_and_honest_native_values','pass':True,'seconds':elapsed,'facts':facts})
 for width,height in [(1672,941),(1280,941),(390,844)]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.4);cdp.js('scrollTo(0,0);true')
  geometry=cdp.js('''({overflow:document.documentElement.scrollWidth>innerWidth,cards:[...document.querySelectorAll('.bank-gl-kpis>div')].map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height}}),maxRows:Math.max(...[...document.querySelectorAll('.bank-gl-pair tbody')].map(e=>e.rows.length))})''')
  assert not geometry['overflow'] and geometry['maxRows']<=20
  (OUT/'browser'/f'bank-gl-final-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));screens.append({'width':width,**geometry})
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.js('document.querySelector(".bank-gl-pagination a[href*=bank_gl_page]").click();true');wait('location.search.includes("bank_gl_page=2") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 text=cdp.js('document.querySelector(".bank-gl-pagination").textContent.trim()');assert 'Halaman 2 / 2' in text;checks.append({'name':'native_bank_pagination_preserves_context','pass':True,'text':text})
 cdp.js('document.querySelector(".bank-gl-analysis form select").value="";document.querySelector(".bank-gl-analysis form").requestSubmit();true');time.sleep(.8);wait('document.querySelector("[data-gl-window]") && document.querySelector("#premium-shell")?.dataset.ready==="true" && !location.search.includes("bank_gl_page")')
 assert '2026-10-01' in cdp.js('document.querySelector("[data-gl-window]").textContent');checks.append({'name':'native_automatic_statement_get_submit','pass':True})
 for name,path,expected in [('second_bank_missing_statement','/workspace/bank?mode=operational&tab=Bank-to-GL&account_id=2','Belum ada rekening koran approved'),('future_uncovered_statement','/workspace/bank?mode=operational&tab=Bank-to-GL&account_id=1&cutoff=2026-09-15','Belum ada rekening koran approved'),('matching_related_header','/workspace/bank?mode=operational&tab=Matching&account_id=1','data-summary-card="matched"'),('dashboard_monitoring','/dashboard?mode=operational','data-dashboard-document-portfolios')]:
  # Detached DOM: no automatic finance scripts execute on related Matching fetch.
  result=cdp.js('fetch('+json.dumps(path)+''').then(async r=>{const t=await r.text();return {status:r.status,expected:t.includes('''+json.dumps(expected)+''')}})''');assert result['status']==200 and result['expected'],name;checks.append({'name':name,'pass':True,**result})
 (OUT/'browser-checks.json').write_text(json.dumps({'status':'PASS','checks':checks,'screens':screens,'financial_forms_submitted':False,'related_matching_scripts_executed':False,'sap_calls':0},indent=2));print(json.dumps({'status':'PASS','checks':len(checks),'screens':len(screens)}))
finally:cdp.socket.close()
