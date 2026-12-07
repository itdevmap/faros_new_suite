"""Only attaches to this task's owned isolated browser. No financial POSTs."""
import ast, base64, json, tempfile, time, urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-period-filter/2026-11-23/browser'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-browser-transport>','exec'),globals())
profile=next(p for p in sorted(Path(tempfile.gettempdir()).glob('faros-dashboard-period-*'),key=lambda p:p.stat().st_mtime,reverse=True) if (p/'DevToolsActivePort').exists())
port=(profile/'DevToolsActivePort').read_text().splitlines()[0]
pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
c.socket.settimeout(45)
REQUESTS=[];ERRORS=[]
out={'checks':[],'financial_mutations':False}
def wait(expr):
 for _ in range(600):
  try:
   if c.js(expr):return
  except (RuntimeError,TimeoutError):pass
  time.sleep(.1)
 raise RuntimeError('Native period submit did not finish')
for start,end in [('2026-10-01','2026-10-31'),('2026-11-01','2026-11-18'),('2026-10-01','2026-11-18')]:
 previous=c.js('performance.timeOrigin');began=time.monotonic()
 c.js("document.querySelector('[name=period_start]').value="+json.dumps(start)+";document.querySelector('[name=cutoff]').value="+json.dumps(end)+";document.querySelector('[data-dashboard-period-filter]').requestSubmit();true")
 wait('performance.timeOrigin!=='+str(previous)+'&&document.readyState==="complete"&&document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check=c.js('''(()=>{const p=new URL(location.href).searchParams;return {status:performance.getEntriesByType('navigation')[0]?.responseStatus,canonical:!!document.querySelector('[data-canonical-page="dashboard"]'),start:p.get('period_start'),cutoff:p.get('cutoff'),progress:[...document.querySelectorAll('.v3-progress-copy')].map(e=>e.textContent.trim()),overflow:document.documentElement.scrollWidth>innerWidth}})()''')
 check.update(name='native:'+start+':'+end,elapsed_ms=round((time.monotonic()-began)*1000))
 check['pass']=check['canonical'] and check['status']==200 and check['start']==start and check['cutoff']==end and not check['overflow']
 out['checks'].append(check)
 for width in ([1672,390] if end=='2026-10-31' else [1672]):
  c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
  (OUT/f'period-{start}-{end}-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
  if width==390:out['checks'].append({'name':'responsive390','pass':not c.js('document.documentElement.scrollWidth>innerWidth')})
 c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 print(json.dumps(check),flush=True)
for path,expected in [('/dashboard?mode=operational&monitoring=0&environment=Production',409),('/dashboard?mode=operational&monitoring=0&company_ids[]=99999999',409),('/dashboard?mode=operational&monitoring=0&period_start=2026-11-19&cutoff=2026-11-18',302)]:
 nonce=str(time.time_ns());c.js('fetch('+json.dumps(path)+',{redirect:"manual"}).then(r=>window.periodNegative={nonce:'+json.dumps(nonce)+',status:r.status,type:r.type});true')
 wait('window.periodNegative?.nonce==='+json.dumps(nonce));result=c.js('window.periodNegative');passed=result['status']==expected or expected==302 and result['type']=='opaqueredirect'
 out['checks'].append({'name':'negative:'+str(expected),'pass':passed,'status':result['status'],'type':result['type']})
out['status']='PASS' if all(x['pass'] for x in out['checks']) else 'FAIL'
(OUT/'checks.json').write_text(json.dumps(out,indent=2),encoding='utf8');print(json.dumps({'status':out['status'],'count':len(out['checks'])}),flush=True)
raise SystemExit(0 if out['status']=='PASS' else 1)
