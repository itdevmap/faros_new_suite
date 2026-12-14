"""Isolated browser fixtures test delayed read-only recovery; no finance POSTs."""
import ast,json,os,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-movement-speed/2026-12-13'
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
 html='<div data-global-source data-source-revision="audit"></div><div class="bank-summary-wrap" data-bank-summary-pending data-summary-url="/summary-fixture" data-source-revision="audit"><span data-summary-progress>Waiting</span><progress></progress><button data-summary-retry hidden>Retry</button></div>'
 def fixture(mode):
  frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];c.call('Page.setDocumentContent',{'frameId':frame,'html':html})
  script="""(async()=>{
   window.calls=0;window.methods=[];
   const timer=window.setTimeout.bind(window); window.setTimeout=(fn,ms,...args)=>timer(fn,ms===2000?15:ms,...args);
   const mode=MODE;
   window.fetch=async(url,options)=>{
    window.calls++;window.methods.push(options.method);
    if(mode==='failed'&&window.calls===1)throw new Error('fixture');
    const pending=mode==='partial'&&window.calls===1;
    const body=pending?'<b data-available>One account ready</b><span data-summary-progress>Others pending</span><progress></progress><button data-summary-retry hidden>Retry</button>':'<b data-complete>Four accounts ready</b>';
    return new Response(JSON.stringify({pending,source_revision:'audit',html:'<div class="bank-summary-wrap">'+body+'</div>'}),{status:200});
   };
   const m=await import('http://127.0.0.1:8871/js/bank-summary-refresh.js?v=movement-speed');m.mountBankSummary(document);m.mountBankSummary(document);
   if(mode==='source')document.querySelector('[data-global-source]').dataset.sourceRevision='changed';
  })()""".replace('MODE',json.dumps(mode))
  ev(script,True)
 fixture('partial');time.sleep(.025)
 checks.append({'name':'partial_visible_before_complete','passed':ev("!!document.querySelector('[data-available]') && !!document.querySelector('[data-bank-summary-pending]')")})
 time.sleep(.2)
 checks.append({'name':'complete_replaces_pending','passed':ev("!!document.querySelector('[data-complete]') && !document.querySelector('[data-bank-summary-pending]')")})
 checks.append({'name':'get_only','passed':ev("window.methods.length===2 && window.methods.every(x=>x==='GET')")})
 fixture('failed');time.sleep(.08)
 checks.append({'name':'failure_retry_visible','passed':ev("!document.querySelector('[data-summary-retry]').hidden")})
 ev("document.querySelector('[data-summary-retry]').click()");time.sleep(.1)
 checks.append({'name':'delegated_retry_recovers','passed':ev("!!document.querySelector('[data-complete]')")})
 fixture('source');time.sleep(.1)
 checks.append({'name':'source_change_cancels','passed':ev("window.calls===0")})
 source=(ROOT/'faros-app/public/js/control-v3.js').read_text(encoding='utf8').replace("import { mountShell } from './v3-shell.js';",'').replace('export async function','async function')
 checks.append({'name':'bootstrap_syntax','passed':ev('(()=>{new Function('+json.dumps(source)+');return true})()') is True})
 (OUT/'browser-checks.json').write_text(json.dumps(checks,indent=2));c.call('Browser.close')
finally:
 if browser:
  try:browser.wait(timeout=10)
  except subprocess.TimeoutExpired:browser.terminate();browser.wait(timeout=10)
print(json.dumps(checks))
if not all(x['passed'] for x in checks):raise SystemExit(1)
