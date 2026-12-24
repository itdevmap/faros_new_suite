from pathlib import Path
import datetime,json,os,subprocess,time,urllib.parse
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent; OUT=ROOT/'docs/evidence/closing/2026-12-23/company-switch-01'
assert not (OUT/'browser-related-final.json').exists()
inv=json.loads((OUT/'inventory.json').read_text()); tasks=json.loads((OUT/'after-global.json').read_text())['tasks']
checks=[]; timings=[]; errors=[]; requests=[]
def save(): (OUT/'browser-related-final.json').write_text(json.dumps({'checks':checks,'timings':timings,'errors':errors,'requests':requests,'transport':'actual native authenticated HTTP; no replay'},indent=2))
def check(n,v):
 checks.append({'name':n,'passed':bool(v)});save()
 if not v: raise RuntimeError(n)
def ready(page):page.wait_for_function("() => {const s=document.querySelector('[data-closing-state]');return s && document.querySelector('[data-closing][data-mounted=\"1\"]') && JSON.parse(s.textContent).ready;}",timeout=600000)
def apply(page,company,choice):
 f=page.locator('[data-global-source]');f.locator('[name=context_company_id]').select_option(str(company) if company else '');f.locator('[name=source_choice]').select_option(choice)
 with page.expect_navigation(wait_until='domcontentloaded',timeout=45000):f.locator('button[type=submit]').click()
def state(page):return json.loads(page.locator('[data-closing-state]').text_content())
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),headless=True)
 context=browser.new_context(viewport={'width':1440,'height':1000},reduced_motion='reduce')
 cookie=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT));context.add_cookies([cookie]);del cookie
 page=context.new_page();page.on('pageerror',lambda e:errors.append(str(e)[:200]))
 page.on('response',lambda r:requests.append({'path':urllib.parse.urlsplit(r.url).path,'status':r.status,'request_id':r.headers.get('x-request-id')}) if '/closing' in r.url or '/context/source' in r.url else None)
 try:
  page.goto('http://127.0.0.1:8871/closing?tab=cash-flow&end_month=2026-11&company_ids[]='+str(tasks[0]['scope']['ids'][0]),wait_until='domcontentloaded',timeout=45000);ready(page)
  for t in tasks:
   cid=t['scope']['ids'][0];source=next(s for s in inv['sources'] if s['company_id']==cid and s['environment']=='Production' and s['is_active'])
   for label in ['source-first','source-repeat']:
    at=time.perf_counter();apply(page,cid,'sap:'+str(source['id']));ready(page);seconds=round(time.perf_counter()-at,3)
    timings.append({'company':t['company'],'action':label,'seconds':seconds,'input':state(page)['input']});save()
    check(t['company']+':'+label+':only-own-company',state(page)['input']['company_ids']==[cid])
   at=time.perf_counter()
   with page.expect_response(lambda r:urllib.parse.urlsplit(r.url).path=='/closing/detail',timeout=30000) as response:page.locator('[data-closing-target="group:operating"]').first.click()
   r=response.value;d=r.json();page.wait_for_selector('[data-closing-detail-results] tbody',timeout=30000)
   seconds=round(time.perf_counter()-at,3);timings.append({'company':t['company'],'action':'source-operating-detail','seconds':seconds,'http_status':r.status,'rows':len(d.get('rows',[])),'report_total':d.get('report_total')});save()
   check(t['company']+':detail-200',r.status==200);check(t['company']+':detail-only-own-source',all(x['source_id']==source['id'] for x in d['rows']));check(t['company']+':detail-within-five',seconds<=5)
   page.locator('[data-closing-close]').click()
  # Explicit missing source must stop immediately, with N/A and no preparation.
  missing=[c for c in inv['companies'] if c['is_active'] and not any(s['company_id']==c['id'] and s['environment']=='Production' and s['is_active'] for s in inv['sources'])]
  for c in missing:
   at=time.perf_counter();apply(page,c['id'],'faros:Production');page.wait_for_selector('[data-closing-state]',state='attached');seconds=round(time.perf_counter()-at,3)
   timings.append({'company':c['company_code'],'action':'missing-source','seconds':seconds});save()
   check(c['company_code']+':not-financial-ready',not state(page)['ready']);check(c['company_code']+':no-infinite-preparing',page.locator('[data-closing-preparing]').count()==0);check(c['company_code']+':no-fabricated-balances',page.locator('.closing-kpi strong').all_text_contents()==['N/A','N/A','N/A'])
  # Restore all-company context. Its explicit missing member must prevent a total.
  apply(page,None,'faros:Production');check('all-company-preserves-missing-member',not state(page)['ready'] and len(state(page)['input']['company_ids'])==len([c for c in inv['companies'] if c['is_active']]))
  check('no-script-errors',not errors)
  page.locator('[data-closing]').screenshot(path=str(OUT/'browser-missing-source-final.png'))
 finally:
  save()
  try:context.request.post('http://127.0.0.1:8871/logout',form={'_token':page.locator('meta[name=csrf-token]').get_attribute('content')},timeout=15000)
  except Exception:pass
  context.close();browser.close()
