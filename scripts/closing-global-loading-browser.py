"""Native Global Apply -> Closing shell lifecycle with actual sanitized Blade."""
import ast, base64, json, os, re, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-18/loading-01'
PRIVATE = ROOT / 'faros-app/storage/app/private/closing-loading-qa/after'
if (OUT / 'browser-final.json').exists():
    raise RuntimeError('Preserve existing final browser evidence')
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
profile = Path(tempfile.mkdtemp(prefix='faros-closing-global-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
checks, REQUESTS, ERRORS = [], [], []

def markup(name):
    html = (PRIVATE / name).read_text(encoding='utf8')
    return re.sub(r'<script\b(?![^>]*type=["\']application/json["\'])[^>]*>.*?</script>', '', html, flags=re.S | re.I).replace('http://127.0.0.1:8872/', 'http://127.0.0.1:8871/')

def check(name, value):
    checks.append({'name': name, 'passed': bool(value)})
    if not value:
        raise RuntimeError(name)

def wait(expr, seconds=10):
    end = time.monotonic() + seconds
    while time.monotonic() < end:
        try:
            if c.js(expr):
                return True
        except RuntimeError:
            pass  # An expected full READY navigation replaces the JS context.
        time.sleep(.05)
    return False

def load(mode):
    c.call('Page.navigate', {'url': 'http://127.0.0.1:8871/login'})
    wait('document.readyState==="complete"')
    c.call('Page.setDocumentContent', {'frameId': c.call('Page.getFrameTree')['frameTree']['frame']['id'], 'html': markup('initial.html')})
    c.js('history.replaceState({},"","/closing");window.qaMode=' + json.dumps(mode) + ';window.qaRequests=[];window.qaReadyHtml=' + json.dumps(markup('global-applied.html')) + ';' + '''
        const nativeTimer=window.setTimeout.bind(window);window.setTimeout=(fn,ms,...args)=>nativeTimer(fn,ms===5000?15:ms,...args);
        window.fetch=async(url,options={})=>{
            qaRequests.push({url:String(url),method:options.method||'GET'});
            if((options.method||'GET')==='POST' && String(url).endsWith('/context/source')){
                const r=new Response(qaReadyHtml,{headers:{'Content-Type':'text/html'}});
                Object.defineProperty(r,'url',{value:location.origin+'/closing?tab=cash-flow'});return r;
            }
            if(String(url).includes('/closing/status?')){
                if(qaMode==='403'||qaMode==='409'||qaMode==='503')return new Response('',{status:Number(qaMode)});
                if(qaMode==='HTML')return new Response('<p>Session</p>',{headers:{'Content-Type':'text/html'}});
                if(qaMode==='NETWORK')throw new TypeError('Connection unavailable');
                return new Response(JSON.stringify({status:qaMode}),{headers:{'Content-Type':'application/json'}});
            }
            throw Error('Unexpected request');
        };
        const s=document.createElement('script');s.src='/js/premium.js?closing-global-lifecycle';document.body.append(s);true''')
    return wait('document.querySelector("[data-closing]")?.dataset.mounted==="1"')

try:
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    raw_js = c.js
    c.js = lambda expression: raw_js('(()=>eval(' + json.dumps(expression) + '))()')
    c.call('Page.enable'); c.call('Runtime.enable'); c.call('Network.enable')
    for width in [1440, 390]:
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 1000, 'deviceScaleFactor': 1, 'mobile': False})
        check(f'{width}_native_shell_mount', load('PREPARING'))
        check(f'{width}_closing_return_target', c.js('document.querySelector("[name=return_page]").value==="closing"'))
        c.js('document.querySelector("[data-global-source]").requestSubmit();true')
        check(f'{width}_global_apply_displays_ready_result', wait('!document.querySelector("[data-closing-preparing]") && JSON.parse(document.querySelector("[data-closing-state]").textContent).ready'))
        check(f'{width}_styles_loaded_after_partial_navigation', wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(e=>!!e.sheet)'))
        time.sleep(.15)
        check(f'{width}_closing_route_preserved', c.js('location.pathname==="/closing"'))
        check(f'{width}_one_context_post_only', c.js('qaRequests.filter(r=>r.method==="POST").length===1 && qaRequests.filter(r=>r.method==="POST").every(r=>r.url.endsWith("/context/source"))'))
        check(f'{width}_no_page_overflow', c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        c.js('const note=document.createElement("div");note.textContent="ACTUAL BLADE / MOCKED NAVIGATION TRANSPORT / BUKAN BUSINESS UAT";note.style.cssText="position:fixed;bottom:0;right:0;background:#fff8df;padding:5px;font-size:9px;z-index:1000";document.body.append(note);true')
        (OUT / f'global-closing-ready-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']))
    for mode, expected, count in [('403', 'CONTEXT_CHANGED', 1), ('409', 'CONTEXT_CHANGED', 1), ('503', 'STATUS_UNAVAILABLE', 3), ('HTML', 'STATUS_UNAVAILABLE', 3), ('NETWORK', 'STATUS_UNAVAILABLE', 3), ('PREPARING', 'WAIT_EXCEEDED', 24)]:
        check(mode + '_mounted', load(mode))
        check(mode + '_loading_stops', wait('document.querySelector("[data-closing-preparing]")?.dataset.closingPreparationStopped===' + json.dumps(expected)))
        check(mode + '_bounded_status_requests', c.js('qaRequests.filter(r=>r.url.includes("/closing/status?")).length') == count)
        check(mode + '_animation_hidden', c.js('[...document.querySelectorAll("[data-closing-preparing] .closing-skeleton")].every(e=>e.hidden)'))
    REQUESTS.clear()
    load('READY')
    check('ready_navigation_completed', wait('location.pathname==="/login"', 12))
    targets = [urllib.parse.urlsplit(u) for u in REQUESTS if urllib.parse.urlsplit(u).path == '/closing' and urllib.parse.urlsplit(u).query]
    check('ready_navigation_uses_exact_prepared_filters', any(urllib.parse.parse_qs(u.query).get('start_month') == ['2026-11'] and urllib.parse.parse_qs(u.query).get('end_month') == ['2026-11'] and urllib.parse.parse_qs(u.query).get('company_ids[]') == ['4'] for u in targets))
    check('no_unhandled_javascript_errors', not ERRORS)
    result = {'provenance': 'Actual authorized sanitized Blade with native premium/control/Closing modules. Context/status transport mocked; 5s polling timers accelerated. Real POST/middleware/worker are separate feature/runtime evidence. No real financial POST/SAP request/auth browser session.', 'checks': checks, 'errors': ERRORS}
    (OUT / 'browser-final.json').write_text(json.dumps(result, indent=2), encoding='utf8')
    print(json.dumps({'checks': len(checks), 'passed': sum(x['passed'] for x in checks)}))
finally:
    if not (OUT / 'browser-final.json').exists():
        (OUT / 'browser-attempt.json').write_text(json.dumps({'checks': checks, 'errors': ERRORS}, indent=2), encoding='utf8')
    try:
        c.call('Browser.close')
    except Exception:
        pass
    browser.wait(timeout=15)
