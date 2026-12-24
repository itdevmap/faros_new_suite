"""Actual sanitized Blade + native shell navigation, mocked source/status transport only."""
import ast, base64, json, os, re, subprocess, tempfile, time, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-18/loading-01'
PRIVATE = ROOT / 'faros-app/storage/app/private/closing-loading-qa'
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
profile = Path(tempfile.mkdtemp(prefix='faros-closing-loading-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
checks = []

def markup(name):
    html = (PRIVATE / name).read_text(encoding='utf8')
    return re.sub(r'<script\b(?![^>]*type=["\']application/json["\'])[^>]*>.*?</script>', '', html, flags=re.S | re.I).replace('http://127.0.0.1:8872/', 'http://127.0.0.1:8871/')

def check(name, value):
    checks.append({'name': name, 'passed': bool(value)})

def wait(expr, seconds=12):
    end = time.monotonic() + seconds
    while time.monotonic() < end:
        if c.js(expr):
            return True
        time.sleep(.1)
    return False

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
    c.call('Page.enable'); c.call('Runtime.enable')
    c.call('Page.navigate', {'url': 'http://127.0.0.1:8871/login'})
    time.sleep(.4)
    c.call('Emulation.setDeviceMetricsOverride', {'width': 1440, 'height': 1000, 'deviceScaleFactor': 1, 'mobile': False})
    c.call('Page.setDocumentContent', {'frameId': c.call('Page.getFrameTree')['frameTree']['frame']['id'], 'html': markup('before/initial.html')})
    c.js('history.replaceState({},"","/closing");window.qaRequests=[];window.qaStatus="PREPARING";window.fetch=async(url,options={})=>{qaRequests.push({url:String(url),method:options.method||"GET"});if(String(url).includes("/closing/status?"))return new Response(JSON.stringify({status:qaStatus}),{headers:{"Content-Type":"application/json"}});throw Error("Unexpected network request")};const s=document.createElement("script");s.src="/js/premium.js?closing-loading-before";document.body.append(s);true')
    wait('document.querySelector("#premium-shell")?.dataset.ready === "true" || document.querySelector("#premium-shell")?.dataset.ready === "error"')
    time.sleep(6)
    observed = c.js('({shell:document.querySelector("#premium-shell").dataset.ready,mounted:document.querySelector("[data-closing]").dataset.mounted||null,returnPage:document.querySelector("[name=return_page]").value,requests:qaRequests,stopped:document.querySelector("[data-closing-preparing]").dataset.closingPreparationStopped||null})')
    check('native_shell_mounted_closing', observed['mounted'] == '1')
    check('native_shell_started_status_polling', any('/closing/status?' in r['url'] for r in observed['requests']))
    (OUT / 'browser-before.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']))
    (OUT / 'browser-before.json').write_text(json.dumps({'provenance': 'Actual sanitized Blade; native premium/control module boot; mocked status read, no auth session/financial request', 'observed': observed, 'checks': checks}, indent=2), encoding='utf8')
    print(json.dumps({'observed': observed, 'checks': checks}))
finally:
    try:
        c.call('Browser.close')
    except Exception:
        pass
    browser.wait(timeout=15)
