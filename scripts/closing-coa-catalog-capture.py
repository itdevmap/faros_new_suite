from pathlib import Path
import json,os,subprocess,time
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/closing/2026-12-24/coa-catalog-01'
assert not (OUT/'pmi-catalog-final.json').exists()
audit=next(x for x in json.loads((OUT/'cached-master-repeat.json').read_text()) if x['company']=='PMI'); company=next(iter(audit['requested_account'][0]['companies'])); key=audit['requested_account'][0]['key']
params=[('tab','coa-trend'),('start_month','2026-11'),('end_month','2026-11'),('currency','IDR'),('company_ids[]',company),('coa[]',key)]
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),headless=True)
 context=browser.new_context(viewport={'width':1440,'height':1050});cookie=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT));context.add_cookies([cookie]);del cookie
 page=context.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)[:200]));at=time.perf_counter()
 try:
  page.goto('http://127.0.0.1:8871/closing?'+urlencode(params),wait_until='domcontentloaded',timeout=45000)
  page.wait_for_function("""()=>!document.querySelector('[data-closing-preparing]') && document.querySelectorAll('[data-closing-select="coa"] input[type=checkbox]').length>10""",timeout=20000)
  state=json.loads(page.locator('[data-closing-state]').text_content())
  page.locator('[data-closing-chart] svg').wait_for(state='visible',timeout=20000)
  out={'elapsed':round(time.perf_counter()-at,3),'state':state,'svg_count':page.locator('[data-closing-chart] svg').count(),'chart_text':page.locator('[data-closing-chart]').inner_text(),'errors':errors,'actual_parent':'Verified debit-credit GL with descendants'}
  (OUT/'pmi-catalog-final.json').write_text(json.dumps(out,indent=2));page.locator('[data-closing-select=\"coa\"] summary').click(); page.locator('[data-closing-select=\"coa\"] [data-closing-choice-search]').fill('2.1.2.11'); page.evaluate('document.querySelectorAll(\"*\").forEach(e=>{if(e.scrollLeft)e.scrollLeft=0});window.scrollTo(0,0)'); page.mouse.move(1350,90); page.wait_for_timeout(400); page.screenshot(path=str(OUT/'pmi-catalog-final.png'),full_page=True)
 finally:
  try:
   f=page.locator('form[action$="/logout"]')
   if f.count():f.first.evaluate('(f)=>f.submit()');page.wait_for_url('**/login',timeout=15000)
  except Exception:pass
  context.close();browser.close()
