from pathlib import Path
import datetime,json,os,subprocess,time,sys
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/closing/2026-12-23/company-switch-01'
label=sys.argv[1]
result=OUT/('browser-'+label+'.json')
assert not result.exists()
tasks=json.loads((OUT/'after-global.json').read_text())['tasks']
checks=[];timings=[];errors=[];requests=[]
def save():
 result.write_text(json.dumps({'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'checks':checks,'timings':timings,'errors':errors,'requests':requests,'transport':'native authenticated loopback HTTP, actual company Apply through report rendered; no replay'},indent=2))
def check(n,v):
 checks.append({'name':n,'passed':bool(v)});save()
 if not v: raise RuntimeError(n)
def ready(page):
 page.wait_for_function("() => {const s=document.querySelector('[data-closing-state]');return s && document.querySelector('[data-closing][data-mounted=\"1\"]') && JSON.parse(s.textContent).ready;}",timeout=900000)
def switch(page,t,round_name):
 form=page.locator('[data-global-source]')
 form.locator('select[name=context_company_id]').select_option(str(t['scope']['ids'][0]))
 form.locator('select[name=source_choice]').select_option('faros:Production')
 before=len(requests);start=time.perf_counter()
 with page.expect_navigation(wait_until='domcontentloaded',timeout=45000):form.locator('button[type=submit]').click()
 shell=time.perf_counter()-start
 ready(page)
 elapsed=time.perf_counter()-start
 state=json.loads(page.locator('[data-closing-state]').text_content())
 kpis=page.locator('.closing-kpi strong').all_text_contents()
 timings.append({'company':t['company'],'round':round_name,'shell_seconds':round(shell,3),'ready_render_seconds':round(elapsed,3),'input':state['input'],'kpis':kpis,'requests':requests[before:]});save()
 check(t['company']+':'+round_name+':correct-company',state['input']['company_ids']==t['scope']['ids'])
 check(t['company']+':'+round_name+':no-placeholder',not page.locator('[data-closing-preparing]').count())
 check(t['company']+':'+round_name+':financial-ready',state['ready'])
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),headless=True)
 context=browser.new_context(viewport={'width':1440,'height':1000},reduced_motion='reduce')
 cookie=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT))
 context.add_cookies([cookie]);del cookie
 page=context.new_page();page.on('pageerror',lambda e:errors.append(str(e)[:220]))
 def response(r):
  if '/closing' in r.url or '/context/source' in r.url:
   requests.append({'path':r.url.split('127.0.0.1:8871')[-1],'status':r.status,'request_id':r.headers.get('x-request-id')})
 page.on('response',response)
 try:
  page.goto('http://127.0.0.1:8871/closing?tab=cash-flow&end_month=2026-11&company_ids[]='+str(tasks[0]['scope']['ids'][0]),wait_until='domcontentloaded',timeout=45000)
  check('authenticated','/login' not in page.url)
  for name in ['initial','repeat']:
   for task in tasks:switch(page,task,name)
  check('no-script-errors',not errors)
  page.locator('[data-closing]').screenshot(path=str(OUT/('browser-'+label+'.png')))
 finally:
  save()
  try:
   token=page.locator('meta[name=csrf-token]').get_attribute('content');context.request.post('http://127.0.0.1:8871/logout',form={'_token':token},timeout=10000)
  except Exception:pass
  context.close();browser.close()
