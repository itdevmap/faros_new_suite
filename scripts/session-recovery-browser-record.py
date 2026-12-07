"""Own real session contention and browser recovery. No cookie/token is printed or persisted."""
import ast,base64,json,tempfile,time,urllib.request,subprocess
from pathlib import Path
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/session-recovery/2026-11-22';REQUESTS=[];ERRORS=[]
t=ast.parse((R/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-session-cdp>','exec'),globals())
p=next(p for p in sorted(Path(tempfile.gettempdir()).glob('faros-session-recovery-*'),key=lambda p:p.stat().st_mtime,reverse=True) if (p/'DevToolsActivePort').is_file());port=(p/'DevToolsActivePort').read_text().splitlines()[0];pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(x['webSocketDebuggerUrl'] for x in pages if x['type']=='page' and x.get('url','').startswith('http://127.0.0.1:8871/context')))
c.socket.settimeout(45) # The real server intentionally waits15seconds for the session lease.
def wait(expr):
 for _ in range(500):
  if c.js(expr):return
  time.sleep(.1)
 raise RuntimeError('Own browser state timeout')
def capture(name,width=1672,height=941):
 c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':width<600});time.sleep(.2);(O/'browser'/f'{name}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 return c.js('({width:innerWidth,overflow:document.documentElement.scrollWidth>innerWidth})')
csrf=c.js("document.querySelector('meta[name=csrf-token]').content");choice=c.js("document.querySelector('select[name=source_choice]')?.value")
cookies=c.call('Network.getCookies',{'urls':['http://127.0.0.1:8871']})['cookies'];cookie=next(x for x in cookies if 'session' in x['name'].lower());hold=None
result={'checks':[],'screens':[],'financial_forms_submitted':False,'held_session':'own authenticated isolated browser only'}
try:
 hold=subprocess.Popen(['php',str(R/'scripts/session-recovery-hold.php')],cwd=R,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0));hold.stdin.write(json.dumps({'name':cookie['name'],'value':cookie['value']})+'\n');hold.stdin.flush();cookie.clear();cookies.clear();assert hold.stdout.readline().strip()=='HELD'
 started=time.monotonic();c.call('Page.navigate',{'url':'http://127.0.0.1:8871/context'});wait('document.readyState==="complete"&&!!document.querySelector("[data-session-recovery]")');c.js("document.querySelector('[data-busy-pause]').click();true")
 result['checks'].append({'name':'real_same_session_423_recovery','pass':c.js("document.querySelector('[data-session-recovery]')?.dataset.retrySafe==='1'"),'wait_seconds':round(time.monotonic()-started,1)})
 for width,height in [(1672,941),(390,844)]:
  x=capture('busy-'+str(width),width,height);x['name']='busy';result['screens'].append(x)
 # Mutation request is refused before session/CSRF/action; no source selection replay.
 nonce=str(time.time_ns());c.js("fetch('/context/source',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_token:"+json.dumps(csrf)+",source_choice:'faros:Testing',context_company_id:'1'})}).then(async r=>window.sessionPostProbe={nonce:"+json.dumps(nonce)+",status:r.status,data:await r.json(),busy:r.headers.get('X-Faros-Session-Busy')});true");wait('window.sessionPostProbe?.nonce==='+json.dumps(nonce));post=c.js('({status:window.sessionPostProbe.status,code:window.sessionPostProbe.data.code,retry_safe:window.sessionPostProbe.data.retry_safe,busy:window.sessionPostProbe.busy})');result['checks'].append({'name':'held_post_not_executed','pass':post['status']==423 and post['code']=='SESSION_BUSY' and post['retry_safe'] is False and post['busy']=='1'})
 hold.stdin.write('release\n');hold.stdin.flush();assert hold.stdout.readline().strip()=='RELEASED';hold.wait(timeout=5);hold=None
 c.js("document.querySelector('[data-busy-retry]').click();true");wait('document.readyState==="complete"&&document.querySelector("#premium-shell")?.dataset.ready==="true"');result['checks'].append({'name':'context_recovers_authenticated_without_cookie_reset','pass':c.js('!!document.querySelector("[data-global-source-overview]")') and c.js("document.querySelector('select[name=source_choice]')?.value")==choice});capture('context-recovered')
 # Exercise the shipped recovery script with isolated DOM/storage/time mocks.
 source=(R/'faros-app/public/js/session-recovery.js').read_text();js=r'''(()=>{const source=SOURCE;const mem=new Map();let reloads=0,nextId=0;const timers=new Map();const location={pathname:'/qa-busy',search:'?private=excluded',reload:()=>reloads++};const storage={getItem:k=>mem.get(k)??null,setItem:(k,v)=>mem.set(k,v),removeItem:k=>mem.delete(k)};const make=safe=>{const d=document.implementation.createHTMLDocument();d.body.innerHTML='<main data-session-recovery data-retry-safe="'+safe+'"><p data-busy-status></p><button data-busy-retry></button><button data-busy-pause></button></main>';new Function('document','location','sessionStorage','setTimeout','clearTimeout',source)(d,location,storage,f=>{timers.set(++nextId,f);return nextId},id=>timers.delete(id));return d};for(let i=0;i<5;i++){make('1');const f=[...timers.values()];timers.clear();f.forEach(x=>x())}const bounded=reloads===3&&[...mem.keys()].every(k=>!k.includes('private'));const before=reloads;make('0');const postSafe=timers.size===0&&reloads===before;mem.clear();const pause=make('1');pause.querySelector('[data-busy-pause]').click();return {bounded,postSafe,pauseSafe:timers.size===0,reloads}})()'''.replace('SOURCE',json.dumps(source));logic=c.js(js);result['checks'].append({'name':'bounded_get_post_and_pause_logic','pass':logic['bounded'] and logic['postSafe'] and logic['pauseSafe'],'logic':logic})
 result['status']='PASS' if all(x['pass'] for x in result['checks']) and all(not x['overflow'] for x in result['screens']) else 'FAIL'
 (O/'browser-checks.json').write_text(json.dumps(result,indent=2));print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS' else 1)
finally:
 if hold:
  try:hold.stdin.write('release\n');hold.stdin.flush();hold.wait(timeout=5)
  except (OSError,subprocess.TimeoutExpired):hold.terminate()
