"""Own browser only: mock busy fetch responses, verify no POST replay, then real GET retry."""
import ast,json,tempfile,time,urllib.request,base64
from pathlib import Path
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/session-recovery/2026-11-22';REQUESTS=[];ERRORS=[]
t=ast.parse((R/'scripts/phase01-browser-check.py').read_text(encoding='utf8'));exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<owned-session-ui>','exec'),globals())
p=next(p for p in sorted(Path(tempfile.gettempdir()).glob('faros-session-recovery-*'),key=lambda p:p.stat().st_mtime,reverse=True) if (p/'DevToolsActivePort').is_file());port=(p/'DevToolsActivePort').read_text().splitlines()[0];pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(x['webSocketDebuggerUrl'] for x in pages if x['type']=='page' and x.get('url','').startswith('http://127.0.0.1:8871/context')))
def wait(expr):
 for _ in range(300):
  if c.js(expr):return
  time.sleep(.1)
 raise RuntimeError('Own frontend state timeout')
try:
 c.js("window.qaBusyOriginalFetch=window.fetch;window.qaBusyShell=document.querySelector('#premium-shell');window.qaBusyCalls=[];window.fetch=async(u,o={})=>{window.qaBusyCalls.push(o.method??'GET');return new Response('{}',{status:423,headers:{'X-Faros-Session-Busy':'1'}})};document.dispatchEvent(new CustomEvent('faros:source-change',{detail:{form:document.querySelector('[data-global-source]')}}));true")
 wait("window.qaBusyCalls.length===1&&!document.querySelector('#premium-shell').classList.contains('premium-shell-loading')")
 post=c.js("({samePage:location.pathname==='/context'&&window.qaBusyShell===document.querySelector('#premium-shell'),formEnabled:!document.querySelector('[data-global-source] button').disabled&&!document.querySelector('#main-content').inert,message:document.querySelector('[data-request-status]').textContent.includes('belum dikirim ulang'),calls:window.qaBusyCalls.slice()})")
 c.js("document.querySelector('a[data-premium-nav][href*=dashboard]').click();true");wait("window.qaBusyCalls.length===2&&!document.querySelector('#premium-shell').classList.contains('premium-shell-loading')")
 get=c.js("({samePage:location.pathname==='/context'&&window.qaBusyShell===document.querySelector('#premium-shell'),retry:!!document.querySelector('[data-retry-preview]'),calls:window.qaBusyCalls.slice()})")
 (O/'browser'/'inline-busy.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
 c.js("window.fetch=window.qaBusyOriginalFetch;document.querySelector('[data-retry-preview]').click();true");wait("location.pathname==='/dashboard'&&document.querySelector('#premium-shell')?.dataset.ready==='true'&&!!document.querySelector('[data-dashboard-document-portfolios]')")
 values=c.js("[...document.querySelectorAll('[data-document-outstanding]')].map(e=>e.textContent.trim())")
 out={'post':post,'get':get,'real_get_retry':values,'financial_forms_submitted':False,'source_post_mocked_not_sent':True};out['status']='PASS' if all([post['samePage'],post['formEnabled'],post['message'],post['calls']==['POST'],get['samePage'],get['retry'],get['calls']==['POST','GET'],values==['Rp 1.881.500.251,94','Rp 277.061.257']]) else 'FAIL';(O/'frontend-checks.json').write_text(json.dumps(out,indent=2));print(json.dumps(out));raise SystemExit(0 if out['status']=='PASS' else 1)
finally:
 c.js('if(window.qaBusyOriginalFetch)window.fetch=window.qaBusyOriginalFetch;true')
