"""Isolated browser fixtures test delayed read-only recovery; no finance POSTs."""
import ast,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-availability/2026-12-13'
ERRORS=[];REQUESTS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<transport>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-dashboard-recovery-'));browser=None;checks=[]
try:
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except(OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable')
 c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(1)
 def ev(expr,wait=False):return c.call('Runtime.evaluate',{'expression':expr,'awaitPromise':wait,'returnByValue':True})['result'].get('value')
 html='<div id="premium-shell"><div data-global-source data-source-revision="audit"></div><div data-dashboard-display-pending><span data-dashboard-display-message>Hasil terakhir terverifikasi</span><b data-retained-value>Rp 200.000</b><button data-dashboard-display-retry>Retry</button></div></div>'
 def fixture(mode):
  frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':html})
  script="""(async()=>{
   sessionStorage.setItem('recovery-count','0'); sessionStorage.setItem('recovery-methods','');
   const nativeTimer=window.setTimeout.bind(window); window.setTimeout=(fn,ms,...args)=>nativeTimer(fn,ms===5000?5:ms,...args);
   const mode=MODE;
   window.fetch=async(url,options)=>{
    const n=Number(sessionStorage.getItem('recovery-count'))+1;sessionStorage.setItem('recovery-count',String(n));
    sessionStorage.setItem('recovery-methods',sessionStorage.getItem('recovery-methods')+options.method+',');
    const valid=new URL(url).searchParams.get('display_status')==='1';sessionStorage.setItem('status-url',String(valid));
    const status=mode==='delayed'?(n>31?'READY':'REFRESHING'):(mode==='failed'?(n>1?'READY':'FAILED'):'REFRESHING');
    return new Response(JSON.stringify({status,...(mode==='document'?{document_revision:'new-index'}:{})}),{status:200,headers:{'Content-Type':'application/json'}});
   };
   const m=await import('http://127.0.0.1:8871/js/dashboard-display.js?v=20261213-availability');m.mountDashboardDisplay(document);
   if(mode==='source')document.querySelector('[data-global-source]').dataset.sourceRevision='changed';
  })()""".replace('MODE',json.dumps(mode))
  ev(script,True)
 fixture('delayed')
 checks.append({'name':'retained_values_visible_during_refresh','passed':ev("!!document.querySelector('[data-retained-value]')")})
 for _ in range(100):
  if ev("!document.querySelector('[data-dashboard-display-pending]')"):break
  time.sleep(.05)
 count=int(ev("sessionStorage.getItem('recovery-count')")or 0)
 checks.append({'name':'ready_after_original_30_attempt_limit','passed':count==32 and ev("!document.querySelector('[data-dashboard-display-pending]')"),'requests':count})
 checks.append({'name':'status_get_only','passed':ev("sessionStorage.getItem('status-url')==='true' && !sessionStorage.getItem('recovery-methods').includes('POST')")})
 fixture('failed');time.sleep(.1)
 checks.append({'name':'failure_is_explicit_and_retry_visible','passed':ev("document.querySelector('[data-dashboard-display-message]').textContent.includes('belum siap') && !document.querySelector('[data-dashboard-display-retry]').hidden")})
 ev("document.querySelector('[data-dashboard-display-retry]').click()")
 for _ in range(100):
  if ev("!document.querySelector('[data-dashboard-display-pending]')"):break
  time.sleep(.05)
 checks.append({'name':'manual_retry_recovers','passed':int(ev("sessionStorage.getItem('recovery-count')")or 0)==2 and ev("!document.querySelector('[data-dashboard-display-pending]')")})
 fixture('document')
 for _ in range(100):
  if ev("!document.querySelector('[data-dashboard-display-pending]')"):break
  time.sleep(.05)
 checks.append({'name':'new_native_index_refreshes_while_other_components_prepare','passed':int(ev("sessionStorage.getItem('recovery-count')")or 0)==1 and ev("!document.querySelector('[data-dashboard-display-pending]')")})
 fixture('source');time.sleep(.15)
 checks.append({'name':'source_change_cancels_old_requests','passed':ev("sessionStorage.getItem('recovery-count')==='0'")})
 (OUT/'browser-checks.json').write_text(json.dumps({'provenance':'Isolated Chromium UI fixtures, accelerated timers; no production/mock financial values or finance POST','checks':checks},indent=2));c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
print(json.dumps(checks))
if not all(x['passed'] for x in checks):raise SystemExit(1)
