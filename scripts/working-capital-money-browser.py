"""Focused two-decimal Working Capital amount browser checks; isolated synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/wc-amount-format/2026-12-10/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,($e instanceof Illuminate\\Validation\\ValidationException?json_encode($e->errors()):get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
queue_name='qa_lat_'+secrets.token_hex(6);warm_worker=None;warm_log=None;REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Owned synthetic Testing only; normal browser login; synthetic baselines and explicit QA draft edits; no SAP requests or operational finance changes','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 print(('PASS ' if value else 'FAIL ')+name,flush=True)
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
 profile=Path(tempfile.mkdtemp(prefix='faros-amount-format-qa-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 def event(method,p):
  if method=='Runtime.exceptionThrown':ERRORS.append(p.get('exceptionDetails',{}).get('exception',{}).get('description','runtime_exception'))
  if method=='Network.requestWillBeSent':result['requests'].append({'method':p['request']['method'],'path':urllib.parse.urlparse(p['request']['url']).path})
 cdp.socket.settimeout(45)
 cdp.on_event=event
 for m in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(m)
 cdp.call('Emulation.setFocusEmulationEnabled',{'enabled':True})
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




 base={'mode':'operational','company':str(fixture['company_ids'][0]),'environment':'Testing','currency':'IDR','bank_account_id':fixture['account_ids'][0],'cutoff':fixture['cutoff'],'week_start':fixture['week']}
 def open_tab(tab):
  nav('/workspace/working-capital?'+urllib.parse.urlencode(dict(base,tab=tab)))
  if tab not in ['Ringkasan','Laporan']:wait('document.querySelector("[data-weekly-workspace]")?.dataset.mounted==="1"')
 def search(value,count):
  cdp.js('(()=>{const e=document.querySelector("[data-weekly-invoice-filter] input[name=search]");e.focus();e.value='+json.dumps(value)+';e.dispatchEvent(new Event("input",{bubbles:true}));return true})()')
  wait('document.querySelector("[data-weekly-search-status]")?.textContent==='+json.dumps(str(count)+' invoice sesuai filter.')+' && document.querySelector("[data-weekly-invoice-results]")?.getAttribute("aria-busy")!=="true"')
 def capture(name):
  cdp.js('document.querySelector("[data-weekly-invoice-filter],.wcw-panel,.cc-layout")?.scrollIntoView({block:"start"});true');time.sleep(.2)
  (OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name)
 open_tab('Rencana AP')
 cdp.js('(async()=>{window.Amount=await import("/js/working-capital-money.js");return true})()')
 check('exact_js_rounding_and_big_values',cdp.js('Amount.formatAmount("9007199254740991.1234")==="9.007.199.254.740.991,12" && Amount.formatAmount("999.9950")==="1.000,00" && Amount.formatAmount("-0.0049")==="0,00" && Amount.formatAmount("-0.0050")==="-0,01"'))
 check('localized_parser_normalizes_without_rounding',cdp.js('Amount.parseAmountInput("1.234.567,8912")==="1234567.8912" && Amount.parseAmountInput("1.000")==="1000.0000" && Amount.parseAmountInput("0,00")==="0.0000" && Amount.parseAmountInput("")===""'))
 check('invalid_negative_ambiguous_group_and_excess_precision_rejected',cdp.js('["-1,00","1.23,45","1,23456","1e5","abc"].every(v=>{try{Amount.parseAmountInput(v);return false}catch{return true}})'))
 check('ap_amount_and_reserve_are_grouped_with_two_digits',cdp.js('document.querySelector("[data-field=amount]").value==="300.000,00" && document.querySelector("[data-weekly-reserve]").value==="100.000,00"'))
 # Detached financial execution: only exercise the actual formdata event within the mounted UI.
 cdp.js('''window.formatForm=document.createElement('form');formatForm.innerHTML='<input name="amount" data-wc-amount value="12.3456">';document.querySelector('[data-weekly-workspace]').append(formatForm);Amount.refreshAmountInputs(formatForm);true''')
 check('rounded_display_serializes_original_precision',cdp.js('formatForm.elements.amount.value==="12,35" && new FormData(formatForm).get("amount")==="12.3456"'))
 cdp.js('formatForm.elements.amount.focus();true')
 result['focus_debug']=cdp.js('({value:formatForm.elements.amount.value,raw:formatForm.elements.amount.dataset.amountRaw,edited:formatForm.elements.amount.dataset.amountEdited,focused:document.activeElement===formatForm.elements.amount,inert:!!formatForm.closest("[inert]")})');check('focus_reveals_source_precision',cdp.js('formatForm.elements.amount.value==="12,3456"'))
 cdp.js('formatForm.elements.amount.blur();true')
 check('untouched_focus_blur_never_changes_canonical_amount',cdp.js('formatForm.elements.amount.value==="12,35" && new FormData(formatForm).get("amount")==="12.3456"'))
 cdp.js('formatForm.remove();window.originalMoneyFetch=fetch;window.fetch=(url,options)=>{if(String(url).includes("/capital/weekly/save/weekly_plan"))window.lastMoneyPayload=JSON.parse(options.body.get("plan_payload"));return window.originalMoneyFetch(url,options)};true')
 cdp.js('''(()=>{const row=document.querySelector('[data-weekly-invoice]');window.chosenDocument=row.dataset.document;const e=row.querySelector('[data-field=amount]');e.value='12.500,1256';e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));row.querySelector('[data-field=checked]').click();return true})()''')
 wait('document.querySelector("[data-weekly-save-state]")?.textContent.includes("Draft tersimpan")')
 check('localized_input_saves_four_digit_payload',cdp.js('window.lastMoneyPayload.selections[0].amount==="12500.1256" && document.querySelector("[data-field=amount]").value==="12.500,13"'))
 check('live_total_has_exact_two_decimal_rounding',cdp.js('document.querySelector("[data-wcw-total=ap]").textContent==="Rp 12.500,13"'))
 cdp.js('document.querySelector("[data-field=amount]").focus();document.querySelector("input[name=search]").focus();document.querySelector("[data-field=pic]").value="Synthetic format QA";document.querySelector("[data-field=pic]").dispatchEvent(new Event("change",{bubbles:true}));true')
 wait('document.querySelector("[data-weekly-save-state]").textContent.includes("Draft tersimpan")')
 check('editing_other_field_retains_hidden_original_precision',cdp.js('window.lastMoneyPayload.selections[0].amount==="12500.1256"'))
 search('AP-36',1);search('vend',36)
 check('live_search_preserves_format_and_precision',cdp.js('(()=>{const r=[...document.querySelectorAll("[data-weekly-invoice]")].find(r=>r.dataset.document===window.chosenDocument);return r.querySelector("[data-field=checked]").checked && r.querySelector("[data-field=amount]").value==="12.500,13" && Amount.amountInputValue(r.querySelector("[data-field=amount]"))==="12500.1256"})()'))
 capture('ap-amount-desktop.png')
 open_tab('Rencana AP')
 check('server_reload_proves_persisted_full_precision',cdp.js('JSON.parse(document.querySelector("[data-weekly-state]").textContent).selections[0].amount==="12500.1256" && document.querySelector("[data-field=amount]").value==="12.500,13"'))
 cdp.js('''(()=>{const row=document.querySelector('[data-weekly-invoice]');const e=row.querySelector('[data-field=amount]');e.value='9.999.999,00';e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));return true})()''')
 check('grouped_overallocation_remains_blocked',cdp.js('!!document.querySelector("[data-weekly-invoice][data-invalid]") && document.querySelector("[data-weekly-save]").disabled'))
 cdp.js('''(()=>{const e=document.querySelector('[data-field=amount]');e.value='12.500,1256';e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));return true})()''')
 wait('!document.querySelector("[data-weekly-invoice][data-invalid]") && document.querySelector("[data-weekly-save-state]").textContent.includes("Draft tersimpan")')
 open_tab('Budget Mingguan')
 cdp.js('''document.querySelector('[data-weekly-add-expense]').click();const f=document.querySelector('[data-weekly-expense-form]');f.elements.description.value='Synthetic exact amount expense';f.elements.amount.value='1.234,5678';f.elements.amount.dispatchEvent(new Event('input',{bubbles:true}));f.elements.non_ap.checked=true;f.requestSubmit();true''')
 wait('document.querySelector("[data-weekly-save-state]").textContent.includes("Draft tersimpan") && document.querySelector("[data-weekly-expense-rows]").textContent.includes("Synthetic exact amount expense")')
 check('expense_dialog_normalizes_localized_formdata',cdp.js('document.querySelector("[data-wcw-total=expense]").textContent==="Rp 1.234,57"'))
 open_tab('Budget Mingguan')
 check('expense_keeps_four_decimals_after_reload',cdp.js('JSON.parse(document.querySelector("[data-weekly-state]").textContent).expenses[0].amount==="1234.5678"'))
 open_tab('Saldo Cut-off')
 check('cutoff_displays_grouped_fixed_two_decimals',cdp.js('document.querySelector(".wcw-columns").textContent.includes("Rp 900.000,00")'))
 capture('cutoff-amount-desktop.png')
 open_tab('Ringkasan')
 check('consolidation_table_displays_two_decimals',cdp.js('document.querySelector("[data-cc-total=balance]").textContent.includes("900.000,00")'))
 open_tab('Funding Holding')
 cdp.js('''const f=document.querySelector('[data-weekly-funding-form]');const e=f.elements.amount;e.value='250.000,25';e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));true''')
 check('funding_submission_formdata_is_canonical',cdp.js('new FormData(document.querySelector("[data-weekly-funding-form]")).get("amount")==="250000.2500"'))
 open_tab('Budget vs Actual')
 cdp.js('''const f=[...document.querySelectorAll('form')].find(f=>f.action.includes('/capital/weekly/save/weekly_actual'));window.actualFormatForm=f;f.elements.amount.value='1.234,56';f.elements.amount.dispatchEvent(new Event('input',{bubbles:true}));f.elements.amount.dispatchEvent(new Event('change',{bubbles:true}));true''')
 check('actual_submission_formdata_is_canonical',cdp.js('new FormData(window.actualFormatForm).get("amount")==="1234.5600"'))
 open_tab('Rencana AR');search('cust',36)
 check('ar_inputs_also_display_two_decimals',cdp.js('document.querySelector("[data-field=amount]").value==="200.000,00"'))
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':390,'height':844,'deviceScaleFactor':1,'mobile':True})
 capture('ar-amount-mobile.png')
 check('mobile_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
 check('no_javascript_exceptions',not ERRORS)
 check('no_sap_request',not any('/b1s/' in r['path'] for r in result['requests']))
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
