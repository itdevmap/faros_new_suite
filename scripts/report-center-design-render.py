"""Render/test standalone mockups in Chrome. No login, web server, DB fixture or SAP calls."""
import ast, base64, json, os, subprocess, tempfile, time, urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/report-center-rbac/2026-11-17'
DESIGN=ROOT/'docs/ui/report-center-rbac'
CHECKS=[]; REQUESTS=[]; ERRORS=[]
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP']
exec(compile(ast.unparse(ast.Module(body=nodes,type_ignores=[])),'<existing-cdp-only>','exec'),globals())

def check(name,condition,detail=None):
    CHECKS.append({'name':name,'status':'PASS' if condition else 'FAIL','detail':detail})

browser=cdp=None
profile=Path(tempfile.mkdtemp(prefix='faros-design-chrome-'))
failure=None; screens=[]
try:
    chrome=Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser=subprocess.Popen([str(chrome),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    for method in ['Page.enable','Runtime.enable','Network.enable']:cdp.call(method)
    def goto(name,width):
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False})
        target=(DESIGN/name).as_uri()
        cdp.call('Page.navigate',{'url':target})
        for _ in range(80):
            if cdp.js('location.href=== '+json.dumps(target)+' && document.readyState==="complete"'):break
            time.sleep(.1)
        else:raise RuntimeError('Design page load timeout')
        cdp.js('document.fonts.ready.then(()=>true)')
    def snap(name):
        h=cdp.js('Math.max(document.documentElement.scrollHeight,innerHeight)')
        result=cdp.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':True,'clip':{'x':0,'y':0,'width':cdp.js('innerWidth'),'height':h,'scale':1}})
        (OUT/name).write_bytes(base64.b64decode(result['data']));screens.append(name)
    for page in ['reports.html','roles.html']:
        for width in [1672,1440,1024,390]:
            goto(page,width)
            prefix=page.split('.')[0]+'-'+str(width)
            check(prefix+'-no-page-overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'),cdp.js('({width:innerWidth,scrollWidth:document.documentElement.scrollWidth})'))
            check(prefix+'-images-loaded',cdp.js('Array.from(document.images).every(i=>i.complete&&i.naturalWidth>0)'))
            check(prefix+'-simulation-label',cdp.js('document.querySelector(".mock-banner").innerText.includes("belum diimplementasikan")'))
            check(prefix+'-labeled-controls',cdp.js('Array.from(document.querySelectorAll("input,select,textarea")).every(e=>e.getAttribute("aria-label")||e.closest("label"))'))
            check(prefix+'-disabled-mutating-actions',cdp.js('Array.from(document.querySelectorAll(".btn")).every(e=>e.tagName!=="BUTTON"||e.disabled)'))
            snap(prefix+'.png')
        goto(page,1672)
        expected=6 if page=='reports.html' else 7
        check(page+'-tab-count',cdp.js('document.querySelectorAll("[role=tab]").length')==expected)
        cdp.js('document.querySelectorAll("[role=tab]")[1].click();true')
        check(page+'-mock-tab-feedback',cdp.js('document.querySelectorAll("[role=tab][aria-selected=true]").length===1&&document.querySelector("#design-notice").textContent.includes("fitur backend belum diimplementasikan")'))
        for state in ['loading','empty','error','success']:
            cdp.js('document.querySelector('+json.dumps('[data-state="'+state+'"]')+').click();true')
            check(page+'-design-state-'+state,cdp.js('document.querySelector("#design-notice").getAttribute("data-selected-state")')==state)
        check(page+'-no-financial-form-submission',cdp.js('document.forms.length===0'))
        check(page+'-mint-token',cdp.js('getComputedStyle(document.documentElement).getPropertyValue("--bg").trim()')=='#f1faf4')
        cdp.call('Input.dispatchKeyEvent',{'type':'keyDown','key':'Tab','code':'Tab','windowsVirtualKeyCode':9})
        cdp.call('Input.dispatchKeyEvent',{'type':'keyUp','key':'Tab','code':'Tab','windowsVirtualKeyCode':9})
        check(page+'-keyboard-focus',cdp.js('document.activeElement!==document.body'))
    for page in ['index.html','wireframes.html','comparison.html']:
        goto(page,1440);snap(page.split('.')[0]+'.png')
        check(page+'-no-page-overflow',cdp.js('document.documentElement.scrollWidth<=innerWidth'))
    external=[u for u in REQUESTS if u.startswith(('https://','http://'))]
    check('design-no-network-data-requests',not external,{'count':len(external)})
    check('design-no-javascript-errors',not ERRORS,{'count':len(ERRORS)})
except Exception as e:
    failure=type(e).__name__+': '+str(e)
finally:
    if cdp:
        try:cdp.socket.close()
        except Exception:pass
    if browser:
        browser.terminate()
        try:browser.wait(timeout=8)
        except subprocess.TimeoutExpired:browser.kill();browser.wait(timeout=5)
    # Profile retained in OS temp; no recursive deletion or termination of existing Chrome processes.
    result={'kind':'standalone_design_only','passed':sum(c['status']=='PASS' for c in CHECKS),'failed':sum(c['status']=='FAIL' for c in CHECKS),'checks':CHECKS,'screenshots':screens,'failure':failure,'app_or_database_mutations':False,'own_browser_stopped':browser is not None and browser.poll() is not None}
    (OUT/'design-browser-checks.json').write_text(json.dumps(result,indent=2),encoding='utf8')
    print(json.dumps({k:v for k,v in result.items() if k!='checks'}))
    if failure or result['failed']:raise SystemExit(1)
