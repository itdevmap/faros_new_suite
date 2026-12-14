"""Read-only actual upload-history evidence; normal login, isolated own browser."""
import ast,base64,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/user-role-layout/2026-12-12/browser';OUT.mkdir(parents=True,exist_ok=True)
URL='http://127.0.0.1:8871';REQUESTS=[];ERRORS=[]
result={'checks':[],'scope':'Actual administration user-role controls GET; owned normal login only, no role/security mutation; identities redacted in screenshots'}
browser=cdp=None
try:
 tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
 nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
 src=ast.unparse(ast.Module(body=nodes,type_ignores=[])).replace('message = json.loads(raw)',"message = json.loads(raw)\n            if message.get('method')=='Runtime.exceptionThrown':\n                ERRORS.append('runtime_exception')")
 exec(compile(src,'<existing-owned-transport>','exec'),globals())
 profile=Path(tempfile.mkdtemp(prefix='faros-intake-recovery-'))
 chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
 browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
 def wait(expr,timeout=45):
  start=time.monotonic()
  while time.monotonic()-start<timeout:
   try:
    if cdp.js(expr):return
   except RuntimeError:pass
   time.sleep(.15)
  raise RuntimeError('UI_READINESS_TIMEOUT')
 def check(name,value):
  result['checks'].append({'name':name,'passed':bool(value)})
  if not value:raise RuntimeError(name)
 result['phase']='login'
 cdp.call('Page.navigate',{'url':URL+'/login'});wait('!!document.querySelector("#email")')
 cdp.js("document.querySelector('#email').value="+json.dumps(os.environ['FAROS_UI_QA_EMAIL'])+";document.querySelector('#password').value="+json.dumps(os.environ['FAROS_UI_QA_PASSWORD'])+";document.querySelector('form').requestSubmit();true")
 wait('location.pathname!=="/login" && !!document.querySelector("[data-global-source]")')
 result['phase']='user_table'
 cdp.call('Page.navigate',{'url':URL+'/workspace/administration?tab=Pengguna'})
 wait('document.querySelectorAll("[data-assigned-roles]").length>0')
 cdp.js('window.roleCell=[...document.querySelectorAll("[data-assigned-roles]")].find(e=>e.dataset.assignedRoles==="2");window.addRoleForm=[...document.querySelectorAll("[data-add-role]")].find(e=>e.dataset.addRole==="2");window.lastAdminCell=[...document.querySelectorAll("[data-assigned-roles]")].find(e=>e.dataset.assignedRoles==="1");true')
 check('actual_assigned_role_revoke_buttons_retained',cdp.js('(()=>{const fs=[...roleCell.querySelectorAll("[data-revoke-role]")];return fs.length>=1 && fs.every(f=>f.elements.enabled.value==="0"&&f.elements.role_id.value===f.dataset.revokeRole&&!f.querySelector("button").disabled)})()'))
 check('addition_requires_explicit_selection',cdp.js('(()=>{const s=addRoleForm.querySelector("select");return s.required&&s.value===""&&s.options[0].disabled})()'))
 check('assigned_roles_excluded_from_add_options',cdp.js('(()=>{const ids=[...roleCell.querySelectorAll("[data-revoke-role]")].map(f=>f.dataset.revokeRole);return [...addRoleForm.querySelector("select").options].every(o=>!ids.includes(o.value))})()'))
 check('last_active_system_admin_revoke_disabled',cdp.js('lastAdminCell.querySelector("[data-revoke-role] button").disabled'))
 check('no_legacy_ambiguous_enable_dropdown',cdp.js('document.querySelectorAll("select[name=enabled]").length===0'))
 # Redact only user-identity cells in screenshot artifacts; role controls remain the actual rendered UI.
 cdp.js('[...document.querySelectorAll("td[data-assigned-roles]")].forEach(td=>td.closest("tr").querySelector("td").textContent="Pengguna #"+td.dataset.assignedRoles);true')
 for label,w,h in [('desktop',1672,941),('desktop1366',1366,900),('mobile',390,844)]:
  cdp.call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':False});time.sleep(.4)
  cdp.js('roleCell.closest(".v3-card").scrollIntoView({block:"start"});window.scrollBy(0,-15);true')
  check(label+'_no_page_overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
  if w>1000:
   check(label+'_revoke_buttons_aligned',cdp.js('(()=>{const r=[...document.querySelectorAll("[data-revoke-role] button")].map(b=>b.getBoundingClientRect().left);return Math.max(...r)-Math.min(...r)<1})()'))
   check(label+'_controls_do_not_overlap',cdp.js('(()=>{const forms=[...document.querySelectorAll(".control-role-assignment,.control-role-add")];return forms.every(f=>{const a=f.querySelector(".control-pill,select").getBoundingClientRect(),b=f.querySelector("button").getBoundingClientRect();return a.right<=b.left&&b.right<=f.getBoundingClientRect().right+1})})()'))

  shot=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False});(OUT/(label+'.png')).write_bytes(base64.b64decode(shot['data']))
 check('no_javascript_exceptions',not ERRORS)
 result['failure']=None
except Exception as error:
 result['failure']=type(error).__name__+':'+str(error)[:80]
 if cdp:
  try:result['failure_page']=json.loads(cdp.js('JSON.stringify({path:location.pathname,title:document.title,heading:document.querySelector("h1")?.textContent,assigned:document.querySelectorAll("[data-assigned-roles]").length,alert:document.querySelector("[role=alert]")?.textContent.slice(0,120)})'))
  except Exception:pass
finally:
 if cdp:
  try:cdp.call('Browser.close')
  except Exception:pass
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
 result['javascript_errors']=ERRORS;result['own_browser_stopped']=browser is None or browser.poll() is not None
 (OUT/'results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
 print(json.dumps({'checks':len(result['checks']),'failure':result.get('failure'),'own_browser_stopped':result['own_browser_stopped']}))
 if result.get('failure'):raise SystemExit(1)
