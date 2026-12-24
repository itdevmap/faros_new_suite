from pathlib import Path
import datetime,json,os,subprocess,time,sys
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/closing/2026-12-23/trend-chart-01';label=sys.argv[1];dest=OUT/('browser-'+label+'.json');assert not dest.exists()
refs=json.loads((ROOT/'docs/evidence/closing/2026-12-23/trend-fast-01/actual-parity.json').read_text())['results'];keys=[next(iter(r['samples'])) for r in refs];ids=[r['scope']['ids'][0] for r in refs]
audit=json.loads((OUT/'account-audit.json').read_text());parent_key='source:'+str(audit['source']['id'])+':'+audit['code']
checks=[];requests=[];timings=[];errors=[];performance=[]
def save():dest.write_text(json.dumps({'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'checks':checks,'timings':timings,'errors':errors,'requests':requests,'performance':performance,'basis':'Native authenticated browser, retained actual SAP data; chart decimal parity against canonical source-line evidence'},indent=2))
def check(n,v):
 checks.append({'name':n,'passed':bool(v)});save()
 if not v:raise RuntimeError(n)
def visit(page,name,companies,chosen,mode='consolidated',graph=True):
 q=[('tab','coa-trend'),('start_month','2026-06'),('end_month','2026-11'),('currency','IDR'),('trend_mode',mode)]+[('coa[]',k) for k in chosen]
 if companies is not None:q += [('company_ids[]',i) for i in companies]
 start=time.perf_counter();response=page.goto('http://127.0.0.1:8871/closing?'+urlencode(q),wait_until='domcontentloaded',timeout=45000)
 was_preparing='data-closing-preparing' in response.text()
 page.wait_for_function("""()=>{const x=document.querySelector('[data-closing-state]');return x&&document.querySelector('[data-closing][data-mounted="1"]')&&!document.querySelector('[data-closing-preparing]')&&JSON.parse(x.textContent).ready;}""",timeout=600000)
 if graph:page.locator('[data-closing-chart] svg').wait_for(state='visible',timeout=15000)
 elapsed=round(time.perf_counter()-start,3);s=json.loads(page.locator('[data-closing-state]').text_content());totals=page.locator('.closing-matrix tfoot .closing-amount').all_text_contents()
 timings.append({'case':name,'seconds':elapsed,'initial_preparing':was_preparing,'state':s,'totals':totals});save()
 check(name+':authenticated','/login' not in page.url);check(name+':graph-availability',bool(page.locator('[data-closing-chart] svg').count())==graph)
 for series in s['chart']:
  ref=next((r for r in refs if series['key'] in r['samples']),None)
  if ref:
   expected=list(ref['samples'][series['key']]['series'][str(ref['scope']['ids'][0])].values());check(name+':decimal-parity:'+series['key'],series['values']==expected)
 if graph and not was_preparing:
  performance.append({'case':name,'seconds':elapsed,'under_five':elapsed<5});save()
  if elapsed>=5 and not name.endswith('-repeat'):return visit(page,name+'-repeat',companies,chosen,mode,graph)
 if graph and was_preparing:return visit(page,name+'-prepared',companies,chosen,mode,graph)
 return s,totals
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path=str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),headless=True)
 context=browser.new_context(viewport={'width':1440,'height':1050},reduced_motion='reduce');cookie=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT));context.add_cookies([cookie]);del cookie
 page=context.new_page();page.on('pageerror',lambda e:errors.append(str(e)[:200]));page.on('response',lambda r:requests.append({'url':r.url.split('127.0.0.1:8871')[-1],'status':r.status,'request_id':r.headers.get('x-request-id')}) if '/closing' in r.url else None)
 try:
  s,total=visit(page,'all-including-missing',None,keys)
  check('missing-source:all-three-visible',sorted(c['company_id'] for c in s['chart'])==sorted(ids));check('missing-source:total-unavailable',all(x=='N/A' for x in total));check('missing-source:partial-disclosed',page.locator('[data-closing-trend-partial]').is_visible());check('missing-source:detail-guarded',not s['canDetail'])
  picker=page.locator('[data-closing-select="coa"]');picker.locator('summary').click();search=picker.locator('[data-closing-choice-search]');search.fill(audit['code'])
  inputs=picker.locator('input[type=checkbox]');values=inputs.evaluate_all('(els)=>els.map(e=>e.value)');target=inputs.nth(values.index(parent_key));parent_label=target.evaluate('(e)=>e.closest("label").querySelector("span").firstChild.textContent');target.check()
  search.fill('NO_MATCH_SYNTHETIC_SEARCH_ONLY')
  retained=page.locator('[data-closing-filters]').evaluate('(f)=>new FormData(f).getAll("coa[]")');check('picker:selected-retained-after-search',set(retained)==set(keys+[parent_key]))
  page.evaluate("""()=>{window.__pickerTrace=[];const p=document.querySelector('[data-closing-select="coa"]');p.addEventListener('change',e=>window.__pickerTrace.push({event:'change',value:e.target.value,checked:e.target.checked}),true);document.querySelector('[data-closing-tags]').addEventListener('click',e=>{window.__pickerTrace.push({event:'tag-click',text:e.target.outerHTML});queueMicrotask(()=>window.__pickerTrace.push({event:'after-click',values:[...p.querySelectorAll('input:checked')].map(x=>x.value)}));},true);}""")
  page.get_by_role('button',name='Hapus '+parent_label,exact=True).click();after_click=page.evaluate('window.__pickerTrace');search.fill('')

  retained=page.locator('[data-closing-filters]').evaluate('(f)=>new FormData(f).getAll("coa[]")');timings.append({'case':'picker-retention','expected':keys,'actual':retained,'events':after_click});save();check('picker:removed-stays-removed',set(retained)==set(keys));check('picker:bounded-option-dom',picker.locator('input[type=checkbox]').count()<=120);picker.locator('summary').click()
  page.locator('[data-closing]').screenshot(path=str(OUT/'all-companies-partial.png'))
  for i in range(len(s['chart'])):check('all:company-label:'+str(i),refs[i]['company'] in s['chart'][i]['label'])
  s,total=visit(page,'available-sources',ids,keys);check('native-coa:no-invented-total',all(x=='N/A' for x in total));check('available:detail-allowed',s['canDetail']);page.locator('[data-closing]').screenshot(path=str(OUT/'available-native-coa.png'))
  s,total=visit(page,'per-sbu',ids,keys,'sbu');check('per-sbu:three-series',len(s['chart'])==3)
  # Legend toggle is view-only and must preserve other series.
  legend=page.locator('[data-closing-legend] button');legend.first.click();check('legend:toggle',legend.first.get_attribute('aria-pressed')=='false');legend.first.click()
  page.set_viewport_size({'width':390,'height':900});page.locator('[data-closing]').screenshot(path=str(OUT/'mobile-per-sbu.png'));check('mobile:no-page-overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'));page.set_viewport_size({'width':1440,'height':1050})
  for r,k in zip(refs,keys):
   s,total=visit(page,'single-'+r['company'],r['scope']['ids'],[k]);check('single-'+r['company']+':detail-preserved',s['canDetail']);check('single-'+r['company']+':total-exact',total and total[0]!='N/A')
  s,total=visit(page,'pmi-parent', [audit['source']['company_id']], [parent_key])
  from decimal import Decimal
  closing=Decimal(audit['raw_gl_debit_minus_credit_closing']);expected={}
  for month in reversed(['2026-06','2026-07','2026-08','2026-09','2026-10','2026-11']):
   expected[month]=closing;closing-=Decimal(audit['months'][month])
  check('pmi-parent:all-months-exact',all(Decimal(v)==expected[m] for m,v in zip(['2026-06','2026-07','2026-08','2026-09','2026-10','2026-11'],s['chart'][0]['values'])))
  check('pmi-parent:gl-basis-explicit',s['chart'][0]['basis']=='gl_closing' and page.locator('[data-closing-gl-basis]').is_visible())
  check('pmi-parent:unmapped-report-retained','UNMAPPED' in page.locator('[data-closing-gl-basis]').inner_text())
  check('pmi-parent:real-credit-negative',Decimal(s['chart'][0]['values'][-1])<0)
  page.locator('[data-closing]').screenshot(path=str(OUT/'pmi-hutang-dagang.png'))
  page.set_viewport_size({'width':390,'height':900});page.locator('[data-closing]').screenshot(path=str(OUT/'pmi-hutang-mobile.png'));check('pmi-parent:mobile-no-page-overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'));page.set_viewport_size({'width':1440,'height':1050})
  visit(page,'no-selection',None,[],graph=False);check('no-selection:instruction-visible','Pilih satu' in page.locator('[data-closing-chart]').inner_text());check('no-script-errors',not errors)
 finally:
  try:
   f=page.locator('form[action$="/logout"]')
   if f.count():f.first.evaluate('(f)=>f.submit()');page.wait_for_url('**/login',timeout=15000)
  except Exception:pass
  save();context.close();browser.close()
