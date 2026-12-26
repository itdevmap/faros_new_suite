from pathlib import Path
import json,os,subprocess,time
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent; OUT=ROOT/'docs/evidence/closing/2026-12-24/coa-catalog-01'
import sys
LABEL=sys.argv[1] if len(sys.argv)>1 else 'browser'
assert LABEL.replace('-','').isalnum() and not (OUT/(LABEL+'.json')).exists()
inventory=json.loads((OUT/'initial.json').read_text());checks=[];requests=[];errors=[];rows=[]
def check(name,condition):
 checks.append({'name':name,'pass':bool(condition)})
 if not condition: raise AssertionError(name)
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),headless=True)
 context=browser.new_context(viewport={'width':1440,'height':1000})
 cookie=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT));context.add_cookies([cookie]);del cookie
 page=context.new_page();page.set_default_timeout(10000);page.on('pageerror',lambda e:errors.append(str(e)[:200]));page.on('response',lambda r:requests.append({'url':r.url.split('127.0.0.1:8871')[-1],'status':r.status,'request_id':r.headers.get('x-request-id')}) if '/closing' in r.url else None)
 try:
  for item in inventory:
   if not item['masters']: continue
   source=item['masters'][0]['source_id']; company=next(iter(item['requested_account'][0]['companies']));key='source:'+str(source)+':2.1.2.11'
   params=[('tab','coa-trend'),('start_month','2026-11'),('end_month','2026-11'),('currency','IDR'),('company_ids[]',company),('trend_mode','sbu')]
   at=time.perf_counter();response=page.goto('http://127.0.0.1:8871/closing?'+urlencode(params),wait_until='domcontentloaded',timeout=45000)
   page.locator('[data-closing-select="coa"] [data-closing-choice-catalog]').wait_for(state='attached',timeout=15000)
   elapsed=round(time.perf_counter()-at,3)
   picker=page.locator('[data-closing-select="coa"]');raw=json.loads(picker.locator('[data-closing-choice-catalog]').text_content())
   check(item['company']+' actual catalog count',len(raw)==item['accounts'])
   check(item['company']+' correct source identities',all(str(x['value']).startswith('source:'+str(source)+':') for x in raw))
   check(item['company']+' HTTP200',response.status==200)
   pending=page.locator('[data-closing-preparing]').count()>0
   picker.locator('summary').click();picker.locator('[data-closing-choice-search]').fill('2.1.2.11')
   chosen=picker.locator('input[type=checkbox][value="'+key+'"]')
   chosen.check();check(item['company']+' requested parent selectable',chosen.is_checked())
   check(item['company']+' selected code visible','2.1.2.11' in page.locator('[data-closing-tags]').inner_text())
   picker.locator('summary').click()
   with page.expect_navigation(wait_until='domcontentloaded',timeout=45000):page.locator('[data-closing-filters] button[type=submit]').click()
   check(item['company']+' applied parent name','Hutang Dagang' in page.locator('[data-closing-applied-coa]').inner_text())
   check(item['company']+' selected parent preserved',page.locator('[data-closing-select="coa"] input[value="'+key+'"]').is_checked())
   check(item['company']+' no master-missing message','Master/sumber belum tersedia' not in page.locator('[data-closing-select="coa"]').inner_text())
   if item['company']=='PMI':
    page.evaluate('window.scrollTo(0,0)');page.screenshot(path=str(OUT/(LABEL+'-pmi-coa-available.png')),full_page=True)
   print(json.dumps({'progress':item['company'],'catalog_seconds':elapsed}),flush=True)
   rows.append({'company':item['company'],'catalog_seconds':elapsed,'accounts':len(raw),'initial_report_pending':pending,'applied_report_pending':page.locator('[data-closing-preparing]').count()>0})
  check('no JavaScript errors',not errors)
 except Exception:
  debug=page.evaluate('({url:location.pathname,roots:document.querySelectorAll("[data-closing]").length,states:document.querySelectorAll("[data-closing-state]").length,applied:document.querySelectorAll("[data-closing-applied-coa]").length,title:document.title,text:document.body.innerText.slice(-600)})')
  (OUT/(LABEL+'-failure.json')).write_text(json.dumps(debug,indent=2));page.screenshot(path=str(OUT/(LABEL+'-failure.png')),full_page=True)
  raise
 finally:
  try:
   f=page.locator('form[action$="/logout"]')
   if f.count():f.first.evaluate('(f)=>f.submit()');page.wait_for_url('**/login',timeout=15000)
  finally:context.close();browser.close()
  (OUT/(LABEL+'.json')).write_text(json.dumps({'checks':checks,'rows':rows,'requests':requests,'errors':errors},indent=2))
print(json.dumps({'checks':len(checks),'passed':sum(x['pass'] for x in checks),'rows':rows}))
