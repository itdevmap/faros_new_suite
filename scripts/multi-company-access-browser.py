"""Native browser proof with owned synthetic Testing users and four companies."""
import ast,base64,json,os,secrets,shutil,socket,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/multi-company-access/2026-11-20';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);TAG=secrets.token_hex(6);PASSWORD=secrets.token_hex(24)+'Qa1!';PORT=8892
CHECKPOINT=APP/'storage/app/private/runtime'/('qa-multi-company-'+TAG+'.json')
ENV=os.environ.copy();ENV.update(APP_ENV='testing',FAROS_AR_WORKSPACE='true',BCRYPT_ROUNDS='4')
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'];exec(compile(ast.Module(body=nodes,type_ignores=[]),'<owned-transport>','exec'),globals())
result={'scope':'Synthetic Testing only; no actual role/grant or SAP writes','checks':[]};fixture=None;server=None;browser=None;cdp=None;log=None;failure=None
def qa(mode):
 env=ENV.copy()
 if mode=='seed':env['FAROS_QA_PASSWORD']=PASSWORD
 p=subprocess.run([PHP,str(ROOT/'scripts/multi-company-access-qa.php'),mode,str(CHECKPOINT)],env=env,cwd=ROOT,capture_output=True,text=True,timeout=60,creationflags=FLAGS)
 if p.returncode:raise RuntimeError('QA '+mode+' failed: '+p.stderr[-180:])
 return json.loads(p.stdout)
def check(name,ok):
 result['checks'].append({'name':name,'passed':bool(ok)})
 if not ok:raise RuntimeError('Check failed: '+name)
def wait(expr):
 for _ in range(300):
  try:
   if cdp.js(expr):return
  except RuntimeError:pass
  time.sleep(.1)
 raise RuntimeError('Browser readiness timeout')
def nav(path):
 cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{PORT}'+path});wait('document.readyState==="complete" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
def login(user):
 cdp.call('Page.navigate',{'url':f'http://127.0.0.1:{PORT}/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(user['email'])+";document.querySelector('#password').value="+json.dumps(PASSWORD)+";document.querySelector('form').requestSubmit();true");wait('location.pathname==="/dashboard" && document.querySelector("#premium-shell")?.dataset.ready==="true"')
def choose():
 return cdp.js('''(()=>{const f=document.querySelector('[data-company-access-form]');f.querySelector('[name=user_id]').value='''+json.dumps(str(fixture['users']['target']['id']))+''';const ids='''+json.dumps([str(c['id']) for c in fixture['companies'][:3]])+''';f.querySelectorAll('[name="company_ids[]"]').forEach(e=>e.checked=ids.includes(e.value));f.querySelector('[name=can_view]').value='1';f.querySelector('[name=can_approve]').value='0';return f.querySelectorAll('[name="company_ids[]"]:checked').length===3&&!!f.querySelector('[name=user_id]').value})()''')
def capture(name,width,height):
 cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.3)
 cdp.js("document.querySelector('[data-company-access-form]').scrollIntoView({block:'center'});true")
 geometry=cdp.js("({viewport:[innerWidth,innerHeight],overflow:document.documentElement.scrollWidth>innerWidth,checkboxes:document.querySelectorAll('[name=\"company_ids[]\"]').length,selected:document.querySelectorAll('[name=\"company_ids[]\"]:checked').length,field_width:document.querySelector('.control-company-choices').getBoundingClientRect().width})")
 (OUT/(name+'.png')).write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot',{'format':'png'})['data']));(OUT/(name+'.json')).write_text(json.dumps(geometry,indent=2),encoding='utf8');check(name+'_no_page_overflow',not geometry['overflow']);return geometry
try:
 with socket.socket() as s:
  if s.connect_ex(('127.0.0.1',PORT))==0:raise RuntimeError('QA port occupied; existing process retained')
 fixture=qa('seed');log=(APP/'storage/app/private/runtime'/('multi-company-'+TAG+'.log')).open('w',encoding='utf8')
 server=subprocess.Popen([PHP,'-S',f'127.0.0.1:{PORT}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=ENV,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS)
 for _ in range(100):
  try:urllib.request.urlopen(f'http://127.0.0.1:{PORT}/login',timeout=2);break
  except Exception:time.sleep(.1)
 profile=Path(tempfile.mkdtemp(prefix='faros-multi-company-'));browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=FLAGS)
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable']:cdp.call(method)
 login(fixture['users']['admin']);nav('/workspace/administration?tab=Company%20Access');check('three_company_selection',choose());capture('editor-desktop',1672,941);capture('editor-mobile',390,844)
 for repeat in range(2):
  check('selection_before_save_'+str(repeat+1),choose());cdp.js("window.qaSavePending=true;document.querySelector('[data-company-access-form]').requestSubmit();true");wait('window.qaSavePending!==true && document.querySelector(".control-feedback")?.textContent.includes("Perubahan tersimpan") && document.querySelector("#premium-shell")?.dataset.ready==="true"');proof=qa('verify');result['grant_proof']=proof;check('atomic_signed_save_'+str(repeat+1),proof['three_company_access'] and proof['no_unselected_access'] and proof['signed_events_valid'] and proof['audit_events']==3)
 cdp.js('document.querySelector(\'form[action$="/logout"]\').requestSubmit();true');wait('location.pathname==="/login"');login(fixture['users']['target']);nav('/workspace/ar?mode=operational&cutoff=2026-11-18&currency=IDR')
 options=cdp.js("[...document.querySelector('[name=context_company_id]').options].map(e=>e.value).filter(Boolean).map(Number)");expected=[c['id'] for c in fixture['companies'][:3]];check('global_selector_contains_exact_three_granted_companies',sorted(options)==sorted(expected))
 for company in fixture['companies'][:2]:
  cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'faros:Testing',context_company_id:"+json.dumps(str(company['id']))+"})}).then(r=>window.contextStatus=r.status);true");wait('window.contextStatus!==undefined');check('context_switch_'+company['code'][-1],cdp.js('window.contextStatus===200'));nav('/workspace/ar?mode=operational&cutoff=2026-11-18&currency=IDR');check('selected_company_'+company['code'][-1],cdp.js("document.querySelector('[name=context_company_id]').value==="+json.dumps(str(company['id']))))
 cdp.js("fetch('/context/source',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:document.querySelector('meta[name=csrf-token]').content,source_choice:'faros:Testing',context_company_id:"+json.dumps(str(fixture['companies'][3]['id']))+"})}).then(async r=>window.denialResult={status:r.status,rejected:(await r.text()).includes('Sumber tidak tersedia atau tidak sesuai hak akses/perusahaan.')});true");wait('window.denialResult!==undefined');result['context_denial']=cdp.js('window.denialResult');check('ungranted_company_context_rejected',result['context_denial']['rejected']);proof=qa('verify');check('context_rejection_signed',proof['context_rejections']==1 and proof['context_rejection_signatures_valid']);nav('/workspace/ar?mode=operational&cutoff=2026-11-18&currency=IDR');check('rejection_preserves_previous_company',cdp.js("document.querySelector('[name=context_company_id]').value==="+json.dumps(str(fixture['companies'][1]['id']))))
 cdp.js('document.querySelector(\'form[action$="/logout"]\').requestSubmit();true');wait('location.pathname==="/login"');check('normal_logout',True)
except Exception as e:failure=type(e).__name__+': '+str(e)
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=5)
 if server:server.terminate();server.wait(timeout=10)
 if log:log.close()
 if fixture:
  try:result['retired']=qa('retire')['retired']
  except Exception as e:result['retired']=False;result['retirement_failure']=str(e)
 result.update(failure=failure,processes_stopped=(not server or server.poll() is not None) and (not browser or browser.poll() is not None));(OUT/'browser-results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps(result),flush=True)
 if failure or not result.get('retired') or not result['processes_stopped']:raise SystemExit(1)
