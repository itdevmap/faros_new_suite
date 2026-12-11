"""Focused enabled Production source browser checks; isolated synthetic Testing only."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/sap-production/2026-12-10/browser';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);PASSWORD=secrets.token_hex(24)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');putenv('FAROS_SAP_PRODUCTION_ENABLED=true');putenv('FAROS_SAP_PRODUCTION_TLS_OPT_OUT_ENABLED=true');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,($e instanceof Illuminate\\Validation\\ValidationException?json_encode($e->errors()):get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof Illuminate\\Database\\QueryException?' SQLSTATE:'.($e->errorInfo[0]??'').'/'.($e->errorInfo[1]??''):''));exit(1);}",text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError(p.stderr[-180:])
 return json.loads(p.stdout)
REQUESTS=[];ERRORS=[];server=browser=cdp=log=None;fixture=None;failure=None;result={'scope':'Guarded QA Testing database; synthetic Production source namespace enabled; normal login/global selection; fake metadata verification only; no real SAP or finance','checks':[],'screenshots':[],'requests':[]}
def check(name,value):
 result['checks'].append({'name':name,'passed':bool(value)})
 print(('PASS ' if value else 'FAIL ')+name,flush=True)
 if not value:raise RuntimeError('Check failed: '+name)
try:
 with socket.socket() as probe:
  probe.bind(('127.0.0.1',0));PORT=probe.getsockname()[1]
 fixture=php("config(['queue.default'=>'sync']);$qa=require '../scripts/qa-sap-production.php';echo json_encode($qa->seed("+json.dumps(PASSWORD)+"));")
 env=os.environ.copy();env.update(APP_ENV='testing',QUEUE_CONNECTION='database',FAROS_SAP_PRODUCTION_ENABLED='true',FAROS_SAP_PRODUCTION_TLS_OPT_OUT_ENABLED='true')
 log=(OUT/'server.log').open('w',encoding='utf8');server=subprocess.Popen([PHP,'-d','memory_limit=512M','-S','127.0.0.1:'+str(PORT)+'','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen('http://127.0.0.1:'+str(PORT)+'/login',timeout=2).close();break
  except Exception:time.sleep(.1)
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method') and hasattr(self,'on_event'):\n                self.on_event(message['method'],message.get('params',{}))")
 exec(compile(src,'<owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-sap-production-qa-'));chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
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
 cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('sap:'+str(fixture['testing_id']))+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
 wait('document.querySelector("[data-global-source]")?.elements.source_choice.value==='+json.dumps('sap:'+str(fixture['testing_id']))+' && !document.querySelector(".premium-shell-loading")')



 def page(tab,source=None):
  query={'tab':tab}
  if source is not None:query['source_id']=source
  nav('/workspace/sap?'+urllib.parse.urlencode(query))
 def selected(source):
  return 'document.querySelector(".sap-source-picker select[name=source_id]")?.value==='+json.dumps(str(source))
 def settled(source):
  wait(selected(source)+' && document.querySelector("#premium-shell")?.dataset.ready==="true" && !document.querySelector(".premium-shell-loading") && new URL(document.querySelector("[data-sap-tab]").href).searchParams.get("source_id")==='+json.dumps(str(source)))
 def pick(source):
  cdp.js('''(()=>{const f=document.querySelector('.sap-source-picker');f.closest('details').open=true;f.elements.source_id.value='''+json.dumps(str(source))+''';f.elements.source_id.dispatchEvent(new Event('change',{bubbles:true}));f.querySelector('button').click();return true})()''')
  settled(source)
 def screenshot(name,width=1672,height=941):
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600})
  if not cdp.js('[...document.querySelectorAll("input[name=username],input[name=password]")].every(e=>e.value==="")'):raise RuntimeError('Credential input must be empty before screenshot')
  cdp.js('document.querySelector(".sap-source-picker").closest("details").open=true;scrollTo(0,0);true');time.sleep(.2)
  (OUT/name).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));result['screenshots'].append(name)
 def source_state():
  return php('$ids='+json.dumps(fixture['source_ids'])+';echo json_encode(["sources"=>App\\Models\\SapDataSource::whereIn("id",$ids)->orderBy("id")->get(["id","environment","is_active","version","last_test_at"]),"runs"=>App\\Models\\SapSyncRun::whereIn("sap_data_source_id",$ids)->count(),"snapshots"=>App\\Models\\SapSnapshot::whereIn("sap_data_source_id",$ids)->count()]);')
 page('Data Source');settled(fixture['testing_id'])
 check('default_global_testing_preserved',cdp.js(selected(fixture['testing_id'])))
 check('production_available_in_global_picker',cdp.js('!!document.querySelector('+json.dumps('[data-global-source] option[value="sap:'+str(fixture['production_id'])+'"]')+')'))
 pick(fixture['production_id'])
 check('production_configuration_selection_interactive',cdp.js(selected(fixture['production_id'])+' && !document.querySelector(".sap-source-picker select").inert'))
 check('untested_production_sync_disabled',cdp.js('document.querySelector(".sap-sync-form fieldset").disabled'))
 check('switching_configuration_does_not_apply_global',cdp.js('document.querySelector("[data-global-source]").elements.source_choice.value==='+json.dumps('sap:'+str(fixture['testing_id']))))
 check('mismatched_global_context_has_actionable_hint',cdp.js('!!document.querySelector("[data-sap-global-mismatch]")'))
 for tab in ['Test Koneksi','Sync Periode','Riwayat']:
  selector=json.dumps('[data-sap-tab="'+tab+'"]')
  cdp.js('document.querySelector('+selector+').click();true')
  wait('document.querySelector('+selector+')?.getAttribute("aria-current")==="page" && document.querySelector("#premium-shell")?.dataset.ready==="true" && !document.querySelector(".premium-shell-loading")')
  check('production_persists_in_'+tab.replace(' ','_').lower(),cdp.js(selected(fixture['production_id'])))
 def apply_global(source):
  before=cdp.js('document.querySelector("[data-global-source]").dataset.sourceRevision')
  cdp.js('(()=>{const f=document.querySelector("[data-global-source]");f.elements.source_choice.value='+json.dumps('sap:'+str(source))+';f.elements.source_choice.dispatchEvent(new Event("change"));f.requestSubmit();return true})()')
  wait('document.querySelector("[data-global-source]")?.dataset.sourceRevision!=='+json.dumps(before)+' && !document.querySelector(".premium-shell-loading") && document.querySelector("#premium-shell")?.dataset.ready==="true" && document.querySelector("[data-global-source]")?.elements.source_choice.value==='+json.dumps('sap:'+str(source)))
 apply_global(fixture['production_id'])
 page('Data Source',fixture['production_id']);settled(fixture['production_id'])
 check('global_production_applied_with_config_retained',cdp.js(selected(fixture['production_id'])+' && document.querySelector("[data-global-source]").elements.source_choice.value==='+json.dumps('sap:'+str(fixture['production_id']))))
 check('production_policy_explains_read_only_and_tls',cdp.js('document.body.textContent.includes("Production diizinkan secara read-only.") && document.body.textContent.includes("Pengaturan verifikasi sertifikat mengikuti sumber terpilih dan tercatat di audit.")'))
 check('explicit_source_tls_opt_out_is_visible',cdp.js('document.body.textContent.includes("sesuai pengaturan sumber") && !document.body.textContent.includes("Verifikasi sertifikat TLS wajib aktif.")'))
 check('unverified_connection_still_blocks_sync_after_global_apply',cdp.js('document.querySelector(".sap-sync-form fieldset").disabled'))
 checked=php("$qa=require '../scripts/qa-sap-production.php';echo json_encode($qa->verifyConnection(json_decode("+json.dumps(json.dumps(fixture))+',true)));')
 check('synthetic_connection_verified_through_service_fake',checked)
 page('Data Source',fixture['production_id']);settled(fixture['production_id'])
 check('verified_matching_production_sync_enabled',cdp.js('!document.querySelector(".sap-sync-form fieldset").disabled'))
 check('old_production_gate_absent',cdp.js('!document.body.textContent.includes("Production belum diaktifkan") && !document.body.textContent.includes("@else")'))
 before=source_state();start=len(result['requests'])
 screenshot('production-enabled-desktop.png')
 origin=cdp.js('performance.timeOrigin');cdp.call('Page.reload',{'ignoreCache':True})
 wait('performance.timeOrigin!=='+repr(origin)+' && document.querySelector("#premium-shell")?.dataset.ready==="true"')
 check('refresh_retains_production',cdp.js(selected(fixture['production_id'])))
 screenshot('production-enabled-mobile.png',390,844)
 check('mobile_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
 apply_global(fixture['testing_id'])
 page('Sync Periode',fixture['production_id']);settled(fixture['production_id'])
 check('switch_back_testing_blocks_production_sync',cdp.js('document.querySelector(".sap-sync-form fieldset").disabled && !!document.querySelector("[data-sap-global-mismatch]")'))
 pick(fixture['testing_id'])
 check('testing_configuration_still_selectable',cdp.js(selected(fixture['testing_id'])))
 check('no_browser_sap_or_financial_post',not any('/b1s/' in r['path'] or r['method']!='GET' and r['path']!='/context/source' for r in result['requests'][start:]))
 check('source_versions_activation_and_sync_history_unchanged_by_views',source_state()==before)
 check('no_javascript_exceptions',not ERRORS)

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
