"""Actual user-facing checks in this task's owned isolated browser only."""
import ast,base64,json,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-gl-visibility/2026-11-23/browser'
REQUESTS=[];ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-transport>','exec'),globals())
profile=next(p for p in sorted(Path(tempfile.gettempdir()).glob('faros-bank-gl-visibility-*'),key=lambda p:p.stat().st_mtime,reverse=True) if (p/'DevToolsActivePort').exists())
port=(profile/'DevToolsActivePort').read_text().splitlines()[0];pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.socket.settimeout(45)
out={'checks':[],'financial_forms_submitted':False}
def wait(expr):
 for _ in range(600):
  try:
   if c.js(expr):return
  except (RuntimeError,TimeoutError):pass
  time.sleep(.1)
 raise RuntimeError('Page did not finish')
def capture(name,width=1672):
 c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
 (OUT/(name+'.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
def record(name,passed,**detail):
 out['checks'].append({'name':name,'pass':bool(passed),**detail});print(json.dumps(out['checks'][-1]),flush=True)
card=c.js("({text:document.querySelector('[data-bank-difference-kpi]')?.textContent,href:document.querySelector('[data-bank-difference-kpi]')?.href})")
record('dashboard_october_partial',card['text'] and all(x in card['text'] for x in ['Rp 0','Parsial','1 / 2','2026-10-31']),text=card['text'])
capture('dashboard-verified-desktop')
c.js("document.querySelector('[data-bank-difference-kpi]').click();true")
wait('location.pathname==="/workspace/bank"&&!!document.querySelector("[data-gl-metric=closing_difference]")&&document.querySelector("#premium-shell")?.dataset.ready==="true"')
metrics=c.js("Object.fromEntries([...document.querySelectorAll('[data-gl-metric]')].map(e=>[e.dataset.glMetric,e.textContent.trim()]))")
record('native_card_drill_same_account_date',c.js("new URL(location.href).searchParams.get('account_id')==='1'&&new URL(location.href).searchParams.get('cutoff')==='2026-10-31'"))
record('bank_to_gl_exact_balances',metrics.get('bank_closing')=='Rp 64.154.337,38' and metrics.get('gl_closing')=='Rp 64.154.337,38' and metrics.get('closing_difference')=='Rp 0',metrics=metrics)
capture('bank-to-gl-verified-desktop')
c.call('Page.navigate',{'url':'http://127.0.0.1:8871/dashboard?mode=operational&monitoring=0&period_start=2026-11-01&cutoff=2026-11-18'})
wait('!!document.querySelector("[data-bank-difference-kpi]")&&document.querySelector("#premium-shell")?.dataset.ready==="true"')
text=c.js("document.querySelector('[data-bank-difference-kpi]').textContent")
record('november_no_silent_october_fallback','Belum tersedia' in text and '2026-11-18' in text,text=text)
capture('dashboard-november-unavailable')
c.js("document.querySelector('[name=period_start]').value='2026-10-01';document.querySelector('[name=cutoff]').value='2026-10-31';document.querySelector('[data-dashboard-period-filter]').requestSubmit();true")
wait('new URL(location.href).searchParams.get("cutoff")==="2026-10-31"&&document.readyState==="complete"&&document.querySelector("#premium-shell")?.dataset.ready==="true"')
text=c.js("document.querySelector('[data-bank-difference-kpi]')?.textContent")
record('native_period_submit_retains_partial',text and 'Rp 0' in text and '1 / 2' in text,status=c.js("performance.getEntriesByType('navigation')[0]?.responseStatus"))
capture('dashboard-verified-mobile',390)
record('responsive390',not c.js('document.documentElement.scrollWidth>innerWidth'))
capture('dashboard-final-desktop')
c.js("fetch('/dashboard?mode=operational&monitoring=0&environment=Production').then(r=>window.visibilityNegative=r.status);true")
wait('window.visibilityNegative!==undefined');record('foreign_environment_rejected',c.js('window.visibilityNegative')==409)
out['status']='PASS' if all(x['pass'] for x in out['checks']) else 'FAIL'
(OUT/'checks.json').write_text(json.dumps(out,indent=2),encoding='utf8');print(json.dumps({'status':out['status'],'checks':len(out['checks'])}),flush=True)
raise SystemExit(0 if out['status']=='PASS' else 1)
