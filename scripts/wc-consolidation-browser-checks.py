"""Focused controls/screens against this task's already authenticated owned browser."""
import ast,base64,json,tempfile,time,urllib.request,urllib.parse
from pathlib import Path
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/wc-consolidation/2026-11-22/browser'
REQUESTS=[];ERRORS=[];checks=[];screens=[]
tree=ast.parse((R/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-transport>','exec'),globals())
cdp=None
for folder in sorted(Path(tempfile.gettempdir()).glob('faros-wc-consolidation-*'),key=lambda p:p.stat().st_mtime,reverse=True):
 try:
  port=(folder/'DevToolsActivePort').read_text().splitlines()[0];pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json',timeout=2))
  page=next(p for p in pages if p['type']=='page' and p['url'].startswith('http://127.0.0.1:8871/workspace/working-capital'))
  cdp=CDP(page['webSocketDebuggerUrl']);break
 except Exception:pass
assert cdp,'Task-owned authenticated browser required; never attach other profiles'
cdp.socket.settimeout(45)
for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
def check(name,passed,detail=None):
 checks.append({'name':name,'status':'PASS' if passed else 'FAIL','detail':detail});assert passed,name
def wait(expr):
 for _ in range(600):
  try:
   if cdp.js(expr):return
  except RuntimeError:pass
  time.sleep(.1)
 raise RuntimeError('UI readiness timeout')
def nav(query=''):
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:8871/workspace/working-capital?mode=operational&tab=Ringkasan'+query})
 wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-cash-consolidation]")?.dataset.mounted==="true"')
def state():
 return cdp.js('''(()=>{const p=document.querySelector('[data-cash-consolidation]'),f=p.querySelector('[data-cc-filters]');return {company:f.elements.company.value,account:f.elements.bank_account_id.value,companies:[...p.querySelectorAll('[data-cc-company]')].map(e=>Number(e.dataset.ccCompany)),total:p.querySelector('[data-cc-kpi=balance] strong').textContent,table:p.querySelector('[data-cc-total=balance]').textContent,chart:p.querySelector('[data-cc-chart-total]').dataset.ccChartTotal||null,cutoff:p.dataset.cutoff,currency:p.dataset.currency,scope:p.querySelector('.cc-scope').textContent,bankOptions:[...f.elements.bank_account_id.options].map(e=>({value:e.value,company:e.dataset.company})),overflow:document.documentElement.scrollWidth>innerWidth}})()''')
def native(field,value):
 old=cdp.js('location.href');cdp.js("(()=>{const f=document.querySelector('[data-cc-filters]');f.elements["+json.dumps(field)+"].value="+json.dumps(value)+";"+("f.elements["+json.dumps(field)+"].dispatchEvent(new Event('change',{bubbles:true}));" if field in ['company','currency'] else 'f.requestSubmit();')+'return true})()')
 wait('location.href!=='+json.dumps(old)+' && document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-cash-consolidation]")?.dataset.mounted==="true"')
def capture(name,w=1672,h=941):
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':w<600});cdp.js('scrollTo(0,0);true');time.sleep(.3)
 data=cdp.js('''(()=>{const r=s=>{let b=document.querySelector(s).getBoundingClientRect();return {x:b.x,y:b.y,width:b.width,height:b.height}};return {viewport:[innerWidth,innerHeight],overflow:document.documentElement.scrollWidth>innerWidth,header:r('.cc-heading'),kpis:r('.cc-kpis'),tabs:r('.cc-tabs'),filters:r('.cc-filters'),scope:r('.cc-scope'),table:r('.cc-primary'),composition:r('.cc-composition'),insights:r('.cc-insights'),kpiRects:[...document.querySelectorAll('.cc-kpis article')].map(e=>{let b=e.getBoundingClientRect();return {bottom:b.bottom,top:b.top}})}})()''')
 check(name+' no page overflow',not data['overflow']);check(name+' header does not overlap cards',data['header']['y']+data['header']['height']<=data['kpis']['y']);
 (O/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));(O/(name+'.json')).write_text(json.dumps(data,indent=2));screens.append(name)
try:
 actual=json.loads((R/'docs/evidence/wc-consolidation/2026-11-22/actual.json').read_text())
 expected=actual['results'][1]['result'];available=next(r for r in expected['details'] if r['balance'] is not None);missing=next(r for r in expected['details'] if r['balance'] is None)
 nav('&cutoff=2026-11-15');s=state();check('default all authorized companies, missing balance stays unavailable',s['company']=='all' and len(s['companies'])==len(expected['companies']) and s['chart'] is None)
 nav('&cutoff=2026-10-31');s=state();check('KPI/table/donut share retained exact bank position',s['chart']==expected['totals']['balance'] and s['total']==s['table']);check('partial total is explicitly labeled','PARSI' in s['scope'])
 native('company',str(available['company_id']));s=state();check('native company filter keeps cutoff and dependent accounts',s['companies']==[available['company_id']] and s['cutoff']=='2026-10-31' and all(not a['value'] or int(a['company'])==available['company_id'] for a in s['bankOptions']))
 native('bank_account_id',str(missing['account_id']));s=state();check('native missing-account filter does not reuse prior total',s['account']==str(missing['account_id']) and s['chart'] is None)
 native('bank_account_id',str(available['account_id']));s=state();check('native valid-account filter restores its own balance',s['chart']==available['balance'])
 empty=next(c for c in expected['companies'] if c['accounts']==0);native('company',str(empty['id']));s=state();check('native company change resets account and retains company without banks',s['account']=='' and s['companies']==[empty['id']] and s['chart'] is None)
 native('company','all');native('cutoff','2026-11-15');s=state();check('native cutoff updates every component without stale October total',s['cutoff']=='2026-11-15' and s['chart'] is None)
 nav('&cutoff=2026-10-31&currency=USD');s=state();check('unsupported currency remains separate and unavailable',s['currency']=='USD' and s['chart'] is None)
 nav('&cutoff=2026-10-31');cdp.js('document.querySelector(\'[data-cc-detail-link="'+str(available['company_id'])+'"]\').click();true');check('native company detail opens with masked source evidence',cdp.js('document.querySelector("#cc-accounts-'+str(available['company_id'])+'").open && document.querySelector(".cc-account-details").innerText.includes("••••")'))
 # Follow the existing tab, then return via its real Ringkasan link: partial nav mount is covered too.
 cdp.js('[...document.querySelectorAll(".cc-tabs a")].find(a=>a.textContent.includes("Saldo Cut-off")).click();true');wait('document.querySelector("[data-cash-operations]") && !document.querySelector("[data-cash-consolidation]") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('existing cutoff tab is preserved',cdp.js('document.querySelector("#main-content").innerText.includes("Saldo Cut-off per Rekening")'))
 cdp.js('[...document.querySelectorAll(".control-tabs a")].find(a=>a.textContent.includes("Ringkasan")).click();true');wait('document.querySelector("[data-cash-consolidation]")?.dataset.mounted==="true" && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('return from another tab defaults to all companies',state()['company']=='all')
 native('cutoff','2026-10-31')
 tabs=cdp.js('''(async()=>{const out=[];for(const a of document.querySelectorAll('.cc-tabs a:not([aria-current])')){const response=await fetch(a.href,{headers:{'X-Requested-With':'XMLHttpRequest'}});const html=await response.text();const d=new DOMParser().parseFromString(html,'text/html');out.push({tab:a.textContent.trim(),status:response.status,legacy:!!d.querySelector('[data-cash-operations]'),consolidation:!!d.querySelector('[data-cash-consolidation]')})}return out})()''')
 check('eight related tabs return original operational views',len(tabs)==8 and all(t['status']==200 and t['legacy'] and not t['consolidation'] for t in tabs),tabs)
 denied=cdp.js("fetch('/workspace/working-capital?mode=operational&tab=Ringkasan&company=999999').then(r=>r.status)");check('unauthorized company read denied',denied==404)
 nav('&cutoff=2026-10-31')
 for w,h in [(1672,941),(1280,900),(1024,900),(390,844)]:capture('verified-'+str(w),w,h)
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True});cdp.js('document.querySelector(".cc-side").scrollIntoView();true');time.sleep(.2);(O/'verified-mobile-lower.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 capture('verified-reference-aligned',1940,997);capture('verified-desktop',1672,941)
 check('browser JavaScript errors absent',not ERRORS,ERRORS)
 result={'status':'PASS','checks':checks,'screens':screens,'requests':REQUESTS,'js_errors':ERRORS};(O/'checks.json').write_text(json.dumps(result,indent=2));print(json.dumps({'status':'PASS','checks':len(checks),'screens':len(screens)}))
except Exception as e:
 (O/'checks-failed.json').write_text(json.dumps({'status':'FAIL','checks':checks,'error':type(e).__name__,'reason':str(e),'js_errors':ERRORS},indent=2));raise
