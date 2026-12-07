"""Native isolated Testing AR browser; normal login, real UI workflow, owned processes only."""
import ast,base64,json,os,secrets,socket,subprocess,tempfile,time,urllib.parse,urllib.request,shutil,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';attempt=sys.argv[1] if len(sys.argv)>1 else '01';OUT=ROOT/'docs/evidence/ar-ui-parity/2026-11-19'/('browser-'+attempt);OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
REQUESTS=[];ERRORS=[]
fixture=server=browser=cdp=log=None;failure=None;result={'scope':'Synthetic Testing only; normal login and native source-bound AR actions; no SAP provider requests','checks':[],'screenshots':[],'requests':[]};errors=[]
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as p:
  if p.connect_ex(('127.0.0.1',8890))==0:raise RuntimeError('QA port busy; existing process preserved')
 fixture=php("$q=require '../scripts/qa-ar-workspace.php';echo json_encode($q->seed("+json.dumps(PASSWORD)+"));")
 env=os.environ.copy();env.update(APP_ENV='testing',FAROS_AR_WORKSPACE='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=128M','-S','127.0.0.1:8890','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen('http://127.0.0.1:8890/login',timeout=2).close();break
  except Exception:time.sleep(.1)
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'];src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self, 'on_event'):\n                self.on_event(message['method'], message.get('params', {}))");exec(compile(src,'<owned-ar-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-ar-owned-chrome-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe';browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 def event(method,p):
  if method=='Runtime.exceptionThrown':errors.append('runtime_exception')
  if method=='Network.requestWillBeSent':result['requests'].append({'method':p['request']['method'],'path':urllib.parse.urlparse(p['request']['url']).path})
 cdp.on_event=event
 for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
 def wait(expr,timeout=180):
  start=time.monotonic()
  while time.monotonic()-start<timeout:
   try:
    if cdp.js(expr):return
   except RuntimeError:pass
   time.sleep(.1)
  raise RuntimeError('AR readiness timeout: '+expr[:80])
 def nav(path):
  cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890'+path});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 def login(index):
  cdp.call('Page.navigate',{'url':'http://127.0.0.1:8890/login'});wait('!!document.querySelector("#email")');cdp.js("document.querySelector('#email').value="+json.dumps(fixture['users'][index]['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit(document.querySelector('form button[type=submit]'));true");wait('location.pathname==="/dashboard" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
  cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'sap:"+str(fixture['source_ids'][0])+"'})}).then(()=>window.arContextReady=true);true");wait('window.arContextReady===true')
 def logout():
  cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit(document.querySelector('form[action$=\"/logout\"] button'));true");wait('location.pathname==="/login"')
 login(0)
 query={'mode':'operational','cutoff':'2026-11-02','currency':'IDR','tab':'Dashboard AR','selected':fixture['invoice_id']};path='/workspace/ar?'+urllib.parse.urlencode(query);nav(path)
 check('dashboard_server_page_eight',cdp.js('document.querySelectorAll("[data-ar-invoices] tbody tr").length===8 && document.querySelector(".ar-pagination").innerText.includes("1\u20138")'))
 check('canonical_reference_structure',cdp.js('!!document.querySelector("[data-ar-workspace]") && document.querySelectorAll(".ar-kpi").length===6 && document.querySelectorAll(".ar-bottom-grid>.ar-card").length===4'))
 check('source_context_and_three_statuses_visible',cdp.js('document.body.innerText.includes("SAP Status") && document.body.innerText.includes("Matching FAROS") && document.body.innerText.includes("Workflow FAROS") && document.body.innerText.includes("Read Only")'))
 check('correct_source_unknown_count',cdp.js('document.querySelector(".ar-coverage").innerText.includes("1 invoice belum dapat dipastikan")'))
 check('group_recommendation_and_explainable_weights',cdp.js('document.querySelector(".ar-detail").innerText.includes("Group Incoming Payments") && document.querySelector(".ar-detail").innerText.includes("80/100") && document.querySelector(".ar-detail").innerText.includes("bukan probabilitas")'))
 for width in [1672,1440,1366,1100,768,390]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':width<600});cdp.js('scrollTo(0,0);true');time.sleep(.3)
  geometry=cdp.js('(()=>{const k=[...document.querySelectorAll(".ar-kpi")];return {page_overflow:document.documentElement.scrollWidth>innerWidth,cards_contained:k.every(c=>{const r=c.getBoundingClientRect();return [...c.querySelectorAll("h2,strong,small")].every(x=>{const b=x.getBoundingClientRect();return b.left>=r.left&&b.right<=r.right+1})}),columns:getComputedStyle(document.querySelector(".ar-kpis")).gridTemplateColumns.split(" ").length}})()');check('responsive_no_overlap_'+str(width),not geometry['page_overflow'] and geometry['cards_contained']);layout=cdp.js('(()=>{const r=s=>{const b=document.querySelector(s).getBoundingClientRect();return {x:b.x,y:b.y,width:b.width,height:b.height,bottom:b.bottom,right:b.right}};return {hero:r(".ar-heading"),kpis:r(".ar-kpis"),summary:r(".ar-summary-row"),work:r(".ar-work-grid"),filter:r(".ar-filters"),list:r(".ar-invoice-list"),detail:r(".ar-detail"),bottom:r(".ar-bottom-grid"),footer:r(".ar-detail-footer"),pageHeight:document.documentElement.scrollHeight,tableVisible:[...document.querySelectorAll("[data-ar-invoices] tbody tr")].every(e=>e.getBoundingClientRect().bottom<=document.querySelector(".ar-invoice-list .ar-table-scroll").getBoundingClientRect().bottom+1)}})()');geometry['layout']=layout
  if width>=1260:
   check('three_panels_same_row_'+str(width),abs(layout['filter']['y']-layout['list']['y'])<1 and abs(layout['detail']['y']-layout['list']['y'])<1 and layout['detail']['right']<=width and layout['bottom']['y']>=layout['detail']['bottom'])
   check('reference_row_positions_'+str(width),abs(layout['kpis']['y']-124)<=2 and abs(layout['summary']['y']-217)<=2 and abs(layout['work']['y']-343)<=2 and abs(layout['bottom']['y']-750)<=2)
   check('actions_stay_in_detail_panel_'+str(width),layout['footer']['bottom']<=layout['detail']['bottom'] and layout['footer']['y']>=layout['detail']['y'])
  file='ar-'+str(width)+'.png';(OUT/file).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append({'file':file,**geometry})
  if width==1672:
   dimensions=cdp.call('Page.getLayoutMetrics')['cssContentSize'];cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':int(dimensions['height'])+70,'deviceScaleFactor':1,'mobile':False});time.sleep(.4);full='ar-1672-full.png';layout=cdp.js('({main_left:document.querySelector(".v3-workspace").getBoundingClientRect().left,sidebar_right:document.querySelector(".v3-sidebar").getBoundingClientRect().right})');check('full_page_sidebar_does_not_cover_content',layout['main_left']>=layout['sidebar_right']-1);(OUT/full).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append({'file':full,'full_page':True,'capture':'Tall viewport after layout settles; avoids Chromium beyond-viewport fixed-layer artifact','height':int(dimensions['height'])+70,**layout});cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False});time.sleep(.3)
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 for tab in ['Daftar Invoice','Incoming Payments','Matching Workspace','Outstanding AR','AR Aging','Exception & Review','Approval','Laporan AR']:
  nav('/workspace/ar?'+urllib.parse.urlencode(query|{'tab':tab}));check('native_journey_'+tab,cdp.js('!!document.querySelector("[data-ar-workspace]")'))
 nav('/workspace/ar?'+urllib.parse.urlencode(query|{'tab':'Daftar Invoice','matching_status':'UNMATCHED'}));check('status_filter_server_results',cdp.js('document.querySelector(".ar-invoice-list").innerText.includes("(36)")'))
 nav('/workspace/ar?'+urllib.parse.urlencode(query|{'tab':'Daftar Invoice','page':2}));check('server_side_pagination',cdp.js('document.querySelector(".ar-pagination").innerText.includes("16")'))
 nav('/workspace/ar?'+urllib.parse.urlencode(query|{'page':2}));check('dashboard_second_page_starts_nine',cdp.js('document.querySelectorAll("[data-ar-invoices] tbody tr").length===8 && document.querySelector(".ar-pagination").innerText.includes("9\u201316")'))
 nav(path);cdp.js('document.querySelector(".ar-pagesize select").value="10";document.querySelector(".ar-pagesize-apply").click();true');wait('new URL(location.href).searchParams.get("per_page")==="10" && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('native_footer_page_size_ten',cdp.js('document.querySelectorAll("[data-ar-invoices] tbody tr").length===10'))

 nav(path);cdp.js('document.querySelector(".ar-journeys>summary").click();true');check('nine_journeys_accessible',cdp.js('document.querySelector(".ar-journeys").open && document.querySelectorAll(".ar-tabs>a").length===9'));cdp.js('document.querySelector(".ar-journeys>summary").click();document.querySelector(".ar-period-trigger").click();true');check('header_period_opens_real_filter',cdp.js('document.querySelector("#ar-period-tools").open'));cdp.js('document.querySelector("#ar-period-tools").open=false;document.querySelector(".ar-detail-buttons button[popovertarget=ar-assign-popover]").click();true');check('assignment_popover_native',cdp.js('document.querySelector("#ar-assign-popover").matches(":popover-open")'));cdp.js('document.querySelector("#ar-assign-popover").hidePopover();true')
 nav('/workspace/bank?mode=operational');check('bank_shared_shell_unchanged',cdp.js('!document.querySelector("[data-ar-premium]") && document.querySelector("#premium-shell")?.dataset.ready==="true"'))
 nav('/workspace/ap?mode=operational');check('ap_shared_shell_unchanged',cdp.js('!document.querySelector("[data-ar-premium]") && document.querySelector("#premium-shell")?.dataset.ready==="true"'))

 nav(path);cdp.js("document.querySelector('form[action$=\"/documents/ar/search\"] input[name=query]').value='1001';document.querySelector('form[action$=\"/documents/ar/search\"]').requestSubmit(document.querySelector('form[action$=\"/documents/ar/search\"] button'));true");wait('new URL(location.href).searchParams.has("search") && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('private_search_uses_opaque_token',cdp.js('!location.href.includes("1001") && document.querySelectorAll("[data-ar-invoices] tbody tr").length===1'))
 nav(path);cdp.js("document.querySelector('.ar-detail-buttons button[form=ar-candidate-0]').click();true");wait('new URL(location.href).searchParams.get("tab")==="Approval" && document.body.innerText.includes("DRAFT")');case_id=cdp.js('new URL(location.href).searchParams.get("case_id")');check('native_source_attribution_draft_created',bool(case_id))
 def stage(action,label):
  cdp.js("const f=document.querySelector('form[action$=\"/"+action+"\"]');f.requestSubmit(f.querySelector('button[type=submit]'));true");wait('document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector(".ar-card h3")?.innerText.includes('+json.dumps(label)+')')
 stage('submit','IN REVIEW');check('maker_submit_native',True);logout();login(1);nav('/workspace/ar?'+urllib.parse.urlencode(query|{'tab':'Approval','case_id':case_id}));stage('review','PENDING APPROVAL');check('independent_reviewer_native',True);logout();login(2);nav('/workspace/ar?'+urllib.parse.urlencode(query|{'tab':'Approval','case_id':case_id}));stage('approve','FINALIZED');check('independent_approver_final_snapshot_native',True)
 result['financial_proof']=php("$c=App\\Models\\ReconciliationCase::findOrFail("+json.dumps(case_id)+");$s=App\\Models\\ReconciliationSnapshot::where('reconciliation_case_id',$c->id)->sole();echo json_encode(['status'=>$c->status,'claims'=>App\\Models\\ArAllocationClaim::where('reconciliation_case_id',$c->id)->count(),'open'=>$s->payload['rows'][0]['open_amount'],'source_applied'=>$s->payload['summary']['known_applied'],'proposal'=>$s->payload['proposal']['total']]);")
 check('attribution_does_not_add_second_sap_payment',result['financial_proof']['status']=='approved' and result['financial_proof']['open']=='0.0000' and result['financial_proof']['proposal']=='200000.0000')
 if attempt not in ['01','02','03','04','05','06']:
  logout();login(0);nav('/workspace/ar?'+urllib.parse.urlencode(query|{'selected':fixture['unknown_id']}));cdp.js("const f=document.querySelector('form[action$=\"/documents/ar/exceptions\"]');f.querySelector('select').value='SAP_DATA_CONFLICT';f.requestSubmit(f.querySelector('button[type=submit]'));true");wait('new URL(location.href).searchParams.has("task_id") && document.querySelector("#premium-shell")?.dataset.ready==="true"');task_id=cdp.js('new URL(location.href).searchParams.get("task_id")');check('native_exception_opened',bool(task_id))
  cdp.js("const f=document.querySelector('form[action$=\"/claim\"]');f.requestSubmit(f.querySelector('button[type=submit]'));true");wait('document.querySelector(".ar-task-detail")?.innerText.includes("IN_REVIEW") && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('native_exception_claim',True)
  cdp.js("const f=document.querySelector('form[action$=\"/note\"]');f.querySelector('textarea').value='Synthetic source investigation';f.requestSubmit(f.querySelector('button[type=submit]'));true");wait('document.querySelector(".ar-task-detail")?.innerText.includes("Synthetic source investigation") && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('native_signed_investigation_note',True)
  check('unknown_resolution_requires_fresh_matched_evidence',cdp.js('document.querySelector("form[action$=\\\"/resolve\\\"] button").disabled && !document.querySelector("input[name=result_id][type=text]")'))
  task_path='/workspace/ar?'+urllib.parse.urlencode(query|{'tab':'Exception & Review','task_id':task_id});logout();login(1);nav(task_path);cdp.js("const f=document.querySelector('form[action$=\"/hold\"]');f.requestSubmit(f.querySelector('button[type=submit]'));true");wait('document.querySelector(".ar-task-detail")?.innerText.includes("ON_HOLD") && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('native_supervisor_hold',True)
  cdp.js("const f=document.querySelector('form[action$=\"/correction\"]');f.requestSubmit(f.querySelector('button[type=submit]'));true");wait('document.querySelector(".ar-task-detail")?.innerText.includes("WAITING_SAP") && document.querySelector("#premium-shell")?.dataset.ready==="true"');check('native_sap_correction_request_is_farOS_only',True)
  nav(path);activity=cdp.js('document.querySelector(".ar-activity")?.getAttribute("href")');check('recent_activity_has_real_destination',bool(activity));nav(urllib.parse.urlparse(activity).path);check('native_authenticated_audit_detail',cdp.js('document.body.innerText.includes("Signature event terverifikasi")'))
 check('no_runtime_js_errors',not errors)
except Exception as ex:failure=type(ex).__name__+': '+str(ex)
finally:
 if failure and cdp:
  try:
   (OUT/'failure.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
   result['layout_failure']=cdp.js('(()=>{const rect=e=>{const r=e.getBoundingClientRect();return {left:r.left,right:r.right,width:r.width}};return {width:innerWidth,scroll:document.documentElement.scrollWidth,ready:document.querySelector("#premium-shell")?.dataset.ready,cards:[...document.querySelectorAll(".ar-kpi")].map(c=>({rect:rect(c),children:[...c.querySelectorAll("h2,strong,small")].map(e=>({tag:e.tagName,rect:rect(e)}))})),overflow:[...document.querySelectorAll("#main-content *")].filter(e=>{const r=e.getBoundingClientRect();return r.right>innerWidth+1&&r.width>0}).slice(0,12).map(e=>({tag:e.tagName,class:e.className,rect:rect(e)}))}})()')
  except Exception:pass
 result['js_errors']=errors
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 if server:server.terminate();server.wait(timeout=15)
 if log:log.close()
 if fixture:
  try:result['qa_retired']=php("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$q=require '../scripts/qa-v2-workload.php';echo json_encode($q->retire($f));")
  except Exception:result['qa_retired']=False
 result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None);(OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps({'failure':failure,'checks_passed':sum(x['passed'] for x in result['checks']),'checks_failed':sum(not x['passed'] for x in result['checks']),'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}),flush=True)
 if failure or any(not x['passed'] for x in result['checks']) or not result.get('qa_retired'):raise SystemExit(1)
