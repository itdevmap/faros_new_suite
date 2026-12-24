from pathlib import Path
import datetime,json,os,subprocess,time,sys
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/closing/2026-12-23/trend-fast-01'
label=sys.argv[1]; result=OUT/('browser-'+label+'.json');assert not result.exists()
tasks=json.loads((OUT/'after-code.json').read_text())['tasks']
checks=[];timings=[];errors=[];requests=[]
def save(): result.write_text(json.dumps({'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'checks':checks,'timings':timings,'errors':errors,'requests':requests,'transport':'Native authenticated Chrome; timed through selected chart/table render, not PREPARING response'},indent=2))
def check(name,value):
 checks.append({'name':name,'passed':bool(value)});save()
 if not value: raise RuntimeError(name)
def ready(page):
 page.wait_for_function("""() => {const s=document.querySelector('[data-closing-state]');return s && document.querySelector('[data-closing][data-mounted="1"]') && JSON.parse(s.textContent).ready;}""",timeout=600000)
def state(page): return json.loads(page.locator('[data-closing-state]').text_content())
def submit(page,t,round_name,chosen,mode):
 selector=page.locator('[data-closing-select="coa"]');selector.locator('summary').click()
 while selector.locator('input[type=checkbox]:checked').count():selector.locator('input[type=checkbox]:checked').first.uncheck()
 inputs=selector.locator('input[type=checkbox]');keys=inputs.evaluate_all('(els)=>els.map(e=>e.value)')
 for key in chosen:inputs.nth(keys.index(key)).check()
 selector.locator('summary').click()
 page.locator('select[name=trend_mode]').select_option(mode)
 start=time.perf_counter()
 with page.expect_navigation(wait_until='domcontentloaded',timeout=45000):page.locator('[data-closing-filters] button[type=submit]').click()
 ready(page)
 page.wait_for_function('() => {const s=JSON.parse(document.querySelector("[data-closing-state]").textContent);return s.chart.length>0 && document.querySelector("[data-closing-chart] svg");}')
 elapsed=round(time.perf_counter()-start,3);s=state(page)
 timings.append({'company':t['company'],'round':round_name,'seconds':elapsed,'input':s['input'],'chart':s['chart'],'selected_labels':page.locator('[data-closing-applied-coa]').inner_text()});save()
 check(t['company']+':'+round_name+':selected-exact',s['input']['coa']==chosen)
 check(t['company']+':'+round_name+':company-exact',s['input']['company_ids']==t['scope']['ids'])
 check(t['company']+':'+round_name+':labels-visible',page.locator('[data-closing-applied-coa]').is_visible() and page.locator('[data-closing-tags] .closing-tag').count()==len(chosen))
 check(t['company']+':'+round_name+':real-values',any(v is not None for c in s['chart'] for v in c['values']))
 check(t['company']+':'+round_name+':under-five-seconds',elapsed<5)
 page.locator('[data-closing]').screenshot(path=str(OUT/(t['company'].lower()+'-'+round_name+'.png')))
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),headless=True)
 context=browser.new_context(viewport={'width':1440,'height':1050},reduced_motion='reduce')
 cookie=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT));context.add_cookies([cookie]);del cookie
 page=context.new_page();page.on('pageerror',lambda e:errors.append(str(e)[:220]))
 page.on('response',lambda r: requests.append({'url':r.url.split('127.0.0.1:8871')[-1],'status':r.status,'request_id':r.headers.get('x-request-id')}) if '/closing' in r.url else None)
 try:
  for t in tasks:
   q={k:v for k,v in t['input'].items() if k not in ['start','end','company_ids','coa']};q['company_ids[]']=t['scope']['ids'][0]
   start=time.perf_counter();page.goto('http://127.0.0.1:8871/closing?'+urlencode(q),wait_until='domcontentloaded',timeout=45000);ready(page)
   timings.append({'company':t['company'],'round':'catalog-entry','seconds':round(time.perf_counter()-start,3)});save()
   check(t['company']+':authenticated','/login' not in page.url)
   choices=page.locator('[data-closing-select="coa"] input[type=checkbox]').evaluate_all('(els)=>els.map(e=>({key:e.value,text:e.closest("label").textContent}))')
   check(t['company']+':catalog-available',len(choices)>1)
   movement=next((c for c in choices if 'Mutasi periode' in c['text']),choices[-1]);balance=next((c for c in choices if 'Saldo akhir' in c['text']),choices[0])
   samples=json.loads((OUT/'actual-parity.json').read_text())['results']
   chosen=next(r['input']['coa'] for r in samples if r['company']==t['company'])
   # Checkbox order, like the actual GET form, is catalog order.
   chosen=[c['key'] for c in choices if c['key'] in chosen]
   submit(page,t,'two-accounts',chosen,'consolidated')
   submit(page,t,'changed-account',[chosen[-1]],'sbu')
  page.set_viewport_size({'width':390,'height':900});page.locator('[data-closing]').screenshot(path=str(OUT/'trend-mobile.png'))
  check('mobile-no-page-overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
  check('no-script-errors',not errors)
 finally:
  try:
   f=page.locator('form[action$="/logout"]')
   if f.count():f.first.evaluate('(f)=>f.submit()');page.wait_for_url('**/login',timeout=15000)
  except Exception:pass
  save();context.close();browser.close()
