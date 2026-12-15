"""Authorized static Blade + controlled native ESM checks; never finance POST."""
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/platform-optimization/2026-12-14'
ERRORS=[];checks=[];profile=None;browser=None
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.unparse(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[])),'<transport>','exec'),globals())
def check(name,value):
 checks.append({'name':name,'passed':bool(value)});print(('PASS ' if value else 'FAIL ')+name,flush=True)
 if not value:raise RuntimeError(name)
try:
 profile=Path(tempfile.mkdtemp(prefix='faros-optimization-'))
 browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--no-first-run','--disable-background-networking','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
 for _ in range(100):
  try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
  except (OSError,IndexError):time.sleep(.1)
 pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
 for method in ['Page.enable','Runtime.enable']:c.call(method)
 def wait(expr,timeout=15):
  end=time.monotonic()+timeout
  while time.monotonic()<end:
   if c.js(expr):return
   time.sleep(.03)
  raise RuntimeError(expr)
 def reset():
  c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login?optimization='+str(time.monotonic())});wait('document.readyState==="complete" && !!document.querySelector("#email")')
 for source in [2,3]:
  for module in ['ar','ap']:
   for width in [1440,390]:
    reset();c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':900,'deviceScaleFactor':1,'mobile':False})
    frame=c.call('Page.getFrameTree')['frameTree']['frame']['id'];html=re.sub(r'<script\b[^>]*>.*?</script>','',(OUT/f'actual-{source}-{module}.html').read_text(encoding='utf8'),flags=re.S|re.I)
    c.call('Page.setDocumentContent',{'frameId':frame,'html':html});wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    check(f'{source}_{module}_{width}_ready',c.js('!document.querySelector("[data-document-display]") && document.querySelector("h1").textContent.includes("Rekonsiliasi")'))
    check(f'{source}_{module}_{width}_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
    expected={(2,'ar'):'2.533.420.577',(2,'ap'):'897.825.198',(3,'ar'):'10.761.242.453',(3,'ap'):'8.275.089.702'}[(source,module)]
    check(f'{source}_{module}_{width}_native_amount',c.js('document.body.textContent.includes('+json.dumps(expected)+')'))
    c.js("(()=>{const style=document.createElement('style');style.textContent='.ar-table-scroll tbody,.ar-detail-content,.ar-top-customers,.ar-customer-list,.ar-collection-list{filter:blur(7px)}';document.head.append(style);return true})()")
    c.call('Page.bringToFront');c.js('new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))')
    (OUT/f'actual-{source}-{module}-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
 def mount(mode):
  reset();c.js("document.body.innerHTML='<div data-global-source data-source-revision=one></div><main data-document-display=PREPARING><p data-document-display-message>Preparing</p></main>';window.qa={calls:0,aborted:0};window.nativeTimeout=setTimeout.bind(window);window.setTimeout=(f,ms,...a)=>nativeTimeout(f,ms===5000?5:ms,...a);true")
  c.js('window.qa.mode='+json.dumps(mode)+';'+('document.querySelector("[data-document-display]").dataset.documentRetained="1";' if mode=='retained' else '')+'true')
  c.js("window.fetch=async(url,o={})=>{qa.calls++;if(o.method&&o.method!=='GET')throw Error('POST');if(qa.mode==='network')throw Error('network');if(qa.mode==='hold')return new Promise((resolve,reject)=>o.signal.addEventListener('abort',()=>{qa.aborted++;reject(Error('abort'))}));return {ok:true,redirected:false,json:async()=>({status:['ready','retained'].includes(qa.mode)&&qa.calls>=4?'READY':qa.mode==='failed'?'FAILED':'PREPARING'})}};import('/js/document-workspace-display.js').then(m=>m.mountDocumentWorkspace(document));true")
 mount('ready');wait('!!document.querySelector("#email")');check('ready_get_reloads',True)
 mount('retained');wait('document.body.textContent.includes("Pembaruan selesai")');check('retained_page_does_not_reload_or_discard_editing',c.js('qa.calls===4 && !document.querySelector("#email")'))
 for mode in ['network','failed']:
  mount(mode);wait('document.body.textContent.includes("Coba lagi")');check(mode+'_visible_manual_retry_no_post',c.js('qa.calls===1'))
 mount('hold');wait('qa.calls===1');c.js('document.querySelector("[data-global-source]").dataset.sourceRevision="two";true');wait('qa.aborted===1');check('source_change_aborts',True)
 mount('hold');wait('qa.calls===1');c.js('document.querySelector("[data-document-display]").remove();true');wait('qa.aborted===1');check('navigation_aborts',True)
 check('no_javascript_errors',not ERRORS)
finally:
 (OUT/'browser-checks.json').write_text(json.dumps({'checks':checks,'errors':ERRORS,'provenance':'Static authorized Blade; tables/details blurred in screenshots. Controlled native ESM GET lifecycle; no logged-in business UAT or finance POST.'},indent=2),encoding='utf8')
 if browser:browser.terminate();browser.wait(timeout=10)
 if profile and profile.resolve().parent==Path(tempfile.gettempdir()).resolve() and profile.name.startswith('faros-optimization-'):shutil.rmtree(profile,ignore_errors=True)
