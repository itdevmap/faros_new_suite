"""Focused Bank-to-GL overview browser checks, synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/wc-weekly-workspace/2026-11-22/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,($e instanceof Illuminate\\Validation\\ValidationException?json_encode($e->errors()):get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
queue_name='qa_lat_'+secrets.token_hex(6);warm_worker=None;warm_log=None;REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Owned synthetic Testing weekly workspace; normal browser login; immutable synthetic baselines; no live SAP or local financial mutation','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as probe:
  probe.bind(('127.0.0.1',0));PORT=probe.getsockname()[1]
 fixture=php("config(['queue.default'=>'sync']);$qa=require '../scripts/qa-weekly-workspace.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 php('$u='+str(fixture['user']['id'])+";Illuminate\\Support\\Facades\\DB::table('user_roles')->insertOrIgnore(['user_id'=>$u,'role_id'=>App\\Models\\Role::where('code','finance_supervisor')->value('id')]);echo json_encode(['qa_role'=>true]);")
 env=os.environ.copy();env.update(FAROS_BANK_ASYNC_DISPLAY='true',FAROS_BANK_BATCH_QUEUE=queue_name,APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_BANK_WORKBENCH='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_V2_MATCHING='true',FAROS_V2_COMMAND_CENTER='true',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']),FAROS_HOLDING_COMPANY_IDS=json.dumps([fixture['holding_company_id']]))
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:'+str(PORT)+'','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen('http://127.0.0.1:'+str(PORT)+'/login',timeout=2).close();break
  except Exception:time.sleep(.1)
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self,'on_event'):\n                self.on_event(message['method'],message.get('params',{}))")
 exec(compile(src,'<owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-multiple-allocation-qa-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 def event(method,p):
  if method=='Runtime.exceptionThrown':ERRORS.append(p.get('exceptionDetails',{}).get('exception',{}).get('description','runtime_exception'))
  if method=='Network.requestWillBeSent':result['requests'].append({'method':p['request']['method'],'path':urllib.parse.urlparse(p['request']['url']).path})
 cdp.on_event=event
 for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
 def wait(expr,timeout=120):
  t=time.monotonic()
  while time.monotonic()-t<timeout:
   try:
    if cdp.js(expr):return
   except RuntimeError:pass
   time.sleep(.1)
  raise RuntimeError('Browser readiness timeout: '+str(ERRORS[-1:]))
 def nav(path):
  before=cdp.js('performance.timeOrigin');cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+''+path});wait('performance.timeOrigin!=='+repr(before)+' && document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 cdp.call('Page.navigate',{'url':'http://127.0.0.1:'+str(PORT)+'/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(fixture['user']['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('faros:Testing')+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==='+json.dumps('faros:Testing')+' && !document.querySelector(".premium-shell-loading")')


 base={'mode':'operational','company':'all','environment':'Testing','currency':'IDR','bank_account_id':fixture['account_ids'][0],'cutoff':fixture['cutoff'],'week_start':fixture['week']}
 verification=ROOT/'docs/ui-reference/verification';verification.mkdir(parents=True,exist_ok=True)
 tabs={'Ringkasan':'ringkasan','Saldo Cut-off':'saldo-cutoff','Budget Mingguan':'budget-mingguan','Rencana AR':'rencana-ar','Rencana AP':'rencana-ap','Forecast':'forecast','Funding Holding':'funding-holding','Budget vs Actual':'budget-vs-actual','Laporan':'laporan'}
 for tab,name in tabs.items():
  nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab=tab)))
  check(name+'_rendered',cdp.js('document.body.innerText.includes('+json.dumps(tab)+') && !document.body.innerText.includes("Server Error")'))
  if tab not in ['Ringkasan','Laporan']:wait('document.querySelector("[data-weekly-workspace]")?.dataset.mounted==="1"')
  time.sleep(.4)
  screenshot=base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']);(verification/(name+'-actual.png')).write_bytes(screenshot);result['screenshots'].append(name+'-actual.png')
 check('no_javascript_exception',not ERRORS)
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Rencana AR')))
 check('approved_editor_marks_frozen_stage',cdp.js('document.querySelector("[data-weekly-stage] [aria-current=step]")?.dataset.step==="4"'))
 check('native_ar_rows_and_unchecked_default',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length>0 && !document.querySelector("[data-weekly-invoice] input[type=checkbox]").checked'))
 # Native partial invoice selection is saved through the real authenticated HTTP endpoint.
 cdp.js('(()=>{const row=document.querySelector("[data-weekly-invoice]");row.querySelector("[data-field=amount]").value="25000.5";row.querySelector("input[type=checkbox]").click();return true})()')
 wait('document.querySelector("[data-weekly-save-state]")?.textContent.includes("Draft tersimpan")')
 check('autosave_shows_new_draft_revision_stage',cdp.js('document.querySelector("[data-weekly-stage] [aria-current=step]")?.dataset.step==="1" && document.querySelector("[data-weekly-plan-state]").textContent.includes("draft")'))
 check('ar_partial_autosaved',cdp.js('JSON.parse(document.querySelector("[data-weekly-state]").textContent).selections.length===0 && document.querySelector("[data-weekly-invoice] input[type=checkbox]").checked'))
 cdp.js('(()=>{const a=document.querySelector("[data-weekly-invoice] [data-field=amount]");a.value="999999";a.dispatchEvent(new Event("change",{bubbles:true}));return true})()')
 check('invalid_invoice_blocks_submit_without_financial_mutation',cdp.js('document.querySelector("[data-weekly-submit]").disabled && !!document.querySelector("[data-weekly-invoice][data-invalid]") && !document.querySelector("[data-weekly-confirmed]").checked'))
 cdp.js('(()=>{const a=document.querySelector("[data-weekly-invoice] [data-field=amount]");a.value="25000.5";a.dispatchEvent(new Event("change",{bubbles:true}));return true})()');wait('!document.querySelector("[data-weekly-invoice][data-invalid]") && document.querySelector("[data-weekly-save-state]").textContent.includes("Draft tersimpan")')
 check('valid_correction_restores_draft_actions',cdp.js('!document.querySelector("[data-weekly-save]").disabled'))
 origin=cdp.js('performance.timeOrigin')
 cdp.js('document.querySelector(".wcw-invoice-pager a[href*=invoice_page]").click();true')
 wait('location.search.includes("invoice_page=2") && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('invoice_pagination_uses_spa',cdp.js('performance.timeOrigin==='+repr(origin)))
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Rencana AR',selected_only=1)))
 check('partial_selection_persists_across_page_and_refresh',cdp.js('document.querySelectorAll("[data-weekly-invoice]").length===1 && document.querySelector("[data-field=amount]").value==="25000.5000"'))
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Rencana AP')))
 cdp.js('document.querySelector("[data-weekly-invoice] input[type=checkbox]").click();true');wait('document.querySelector("[data-weekly-save-state]")?.textContent.includes("Draft tersimpan")')
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Budget Mingguan')))
 check('ap_keeps_ar_selection',cdp.js('JSON.parse(document.querySelector("[data-weekly-state]").textContent).selections.length===2'))
 cdp.js('document.querySelector("[data-weekly-add-expense]").click();true')
 cdp.js('(()=>{const f=document.querySelector("[data-weekly-expense-form]");f.elements.description.value="Synthetic payroll browser";f.elements.amount.value="12500.125";f.elements.non_ap.checked=true;f.requestSubmit();return true})()')
 wait('document.querySelector("[data-weekly-save-state]")?.textContent.includes("Draft tersimpan") && document.querySelector("[data-weekly-expense-rows]").textContent.includes("Synthetic payroll browser")')
 check('expense_created_and_exact_live_total',cdp.js('document.querySelector("[data-wcw-total=expense]").textContent.includes("12.500,125")'))
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Budget Mingguan')))
 check('expense_persists_refresh',cdp.js('document.querySelector("[data-weekly-expense-rows]").textContent.includes("Synthetic payroll browser")'))
 (verification/'budget-mingguan-actual.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Rencana AR',selected_only=1)))
 (verification/'rencana-ar-actual.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 check('no_javascript_exception_after_interactions',not ERRORS)
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True});time.sleep(.5)
 check('mobile_no_page_overflow',cdp.js('innerWidth===390 && document.documentElement.clientWidth===390 && document.documentElement.scrollWidth<=390'))
 cdp.js('document.querySelector(".wcw-invoices").scrollIntoView({block:"center"});true');time.sleep(.2)
 check('mobile_table_keeps_exact_viewport',cdp.js('innerWidth===390 && document.documentElement.scrollWidth<=390'))
 (verification/'rencana-ar-mobile-actual.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 cdp.js('document.querySelector("[data-v3-sidebar-toggle]").click();true');check('mobile_navigation_opens',cdp.js('document.querySelector("#premium-shell").classList.contains("v3-mobile-open")'))
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1024,'height':768,'deviceScaleFactor':1,'mobile':False})
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Funding Holding')))
 check('tablet_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
 (verification/'funding-holding-tablet-actual.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
 # Verify native form names/CSRF/pending-state wiring, without approving finance.
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Funding Holding')))
 cdp.js('(()=>{const f=document.querySelector("[data-weekly-funding-form]");f.elements.bank_account_id.value='+str(fixture['account_ids'][0])+';f.elements.target_account_id.value='+str(fixture['account_ids'][1])+';f.elements.leg.value="contribution";f.elements.mechanism.value="cash_pooling";f.elements.date.value='+json.dumps(fixture['week'])+';f.elements.amount.value="1000";f.elements.reason.value="Synthetic native UI funding";const b=f.querySelector("button");b.click();b.click();return true})()')
 wait('document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-weekly-workflow]")?.textContent.includes("holding_leg")')
 check('native_funding_form_saved_and_double_submission_prevented',sum(r['method']=='POST' and r['path']=='/capital/weekly/save/holding_leg' for r in result['requests'])==1)
 cdp.js('document.querySelector("[data-weekly-workflow] form[action$=submit] button").click();true')
 wait('document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-weekly-workflow]")?.textContent.includes("submitted")')
 check('native_funding_submit_remains_separate_from_approval',cdp.js('!document.querySelector("[data-weekly-workflow] form[action$=approve]")'))
 nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab='Saldo Cut-off')))
 cdp.js('(()=>{const f=document.querySelector("form[action$=cutoff]");f.querySelector("input[name=\\"accounts[]\\"]").checked=true;f.querySelector("[data-cutoff-operation=draft]").click();return true})()')
 wait('document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-weekly-workflow]")?.textContent.includes("cutoff_plan")')
 check('native_cutoff_named_operation_survives_pending_disable',cdp.js('document.querySelector("[data-weekly-workflow]").textContent.includes("draft")'))
 check('no_js_error_after_responsive',not ERRORS)
except Exception as e:
 failure=type(e).__name__+': '+str(e)
 if cdp:
  try:
   (OUT/'failure-screen.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']))
   result['layout_failure']=cdp.js('JSON.stringify([...document.querySelectorAll("#main-content > *,[data-weekly-workspace] > *,.wcw-funding-grid > *")].map(e=>({tag:e.tagName,cls:e.className,width:e.getBoundingClientRect().width,right:e.getBoundingClientRect().right,scroll:e.scrollWidth})).filter(e=>e.right>innerWidth))')
  except Exception:pass
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 if server:server.terminate();server.wait(timeout=15)
 if log:log.close()
 if fixture:
  try:result['qa_retired']=php('$f=json_decode('+json.dumps(json.dumps(fixture)) + ",true);$qa=require '../scripts/qa-v2-workload.php';echo json_encode($qa->retire($f));")
  except Exception:result['qa_retired']=False
 result['javascript_errors']=ERRORS;result['failure']=failure;result['processes_stopped']=(server is None or server.poll() is not None) and (browser is None or browser.poll() is not None)
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps({'passed':sum(c['passed'] for c in result['checks']),'failed':sum(not c['passed'] for c in result['checks']),'failure':failure,'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}))
 if failure or not result.get('qa_retired'):raise SystemExit(1)
