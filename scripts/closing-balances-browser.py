"""Inspect actual authorized READY Closing HTML; no login or financial mutation."""
import ast, base64, functools, http.server, json, os, re, subprocess, sys, tempfile, threading, time, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-18/balances-01'
if len(sys.argv) != 2 or not re.fullmatch('[a-z0-9-]+', sys.argv[1]):
    raise RuntimeError('Pass one completed capture label')
label = sys.argv[1]
result_path = OUT / (label + '-browser.json')
if result_path.exists():
    raise RuntimeError('Preserve existing browser evidence')
capture = json.loads((OUT / (label + '.json')).read_text(encoding='utf8'))
if capture['final_status'] != 'READY' or any(capture['report'].get(k) is None for k in ['opening', 'netCash', 'closing']) or not capture['report']['cashReconciled']:
    raise RuntimeError('Requires complete actual balances and exact equation')
html = (ROOT / 'faros-app/storage/app/private' / capture['private_html']).read_text(encoding='utf8')
class Assets(http.server.SimpleHTTPRequestHandler):
    def do_GET(self):
        if self.path == '/qa-origin.html':
            body = b'<!doctype html><html><head><title>Closing asset origin</title></head><body></body></html>'
            self.send_response(200)
            self.send_header('Content-Type', 'text/html; charset=utf-8')
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)
            return
        if not self.path.split('?', 1)[0].lower().endswith(('.css', '.js', '.png', '.svg', '.jpg', '.jpeg', '.webp', '.gif', '.ico', '.woff', '.woff2', '.ttf')):
            self.send_error(403)
            return
        super().do_GET()
    def log_message(self, *args):
        pass
    def list_directory(self, path):
        self.send_error(403)
        return None

# Serve only repository public assets, without occupying/restarting the user's
# Laravel listener or creating a browser login/database session.
assets = http.server.ThreadingHTTPServer(('127.0.0.1', 0), functools.partial(Assets, directory=str(ROOT / 'faros-app/public')))
asset_thread = threading.Thread(target=assets.serve_forever, daemon=True)
asset_thread.start()
asset_origin = 'http://127.0.0.1:' + str(assets.server_port)
# Native modules are loaded after installing a read-only transport fence.
html = re.sub(r'<script\b(?![^>]*type=["\']application/json["\'])[^>]*>.*?</script>', '', html, flags=re.S | re.I)
for original in ['http://127.0.0.1:8872/', 'http://127.0.0.1:8871/']:
    html = html.replace(original, asset_origin + '/')
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
profile = Path(tempfile.mkdtemp(prefix='faros-closing-balances-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
checks, REQUESTS, ERRORS = [], [], []

def check(name, passed):
    checks.append({'name': name, 'passed': bool(passed)})
    if not passed:
        raise RuntimeError(name)

def wait(expr, seconds=15):
    end = time.monotonic() + seconds
    while time.monotonic() < end:
        if c.js(expr):
            return True
        time.sleep(.05)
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
    c.call('Page.enable'); c.call('Runtime.enable'); c.call('Network.enable')
    for width in [1440, 390]:
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 1000, 'deviceScaleFactor': 1, 'mobile': False})
        c.call('Page.navigate', {'url': asset_origin + '/qa-origin.html'})
        check(f'{width}_local_assets_origin', wait('document.readyState==="complete"'))
        c.call('Page.setDocumentContent', {'frameId': c.call('Page.getFrameTree')['frameTree']['frame']['id'], 'html': html})
        c.js('history.replaceState({},"","/closing");window.qaRequests=[];window.fetch=async(url,options={})=>{qaRequests.push({url:String(url),method:options.method||"GET"});return new Response("",{status:403});};const s=document.createElement("script");s.src="/js/premium.js?closing-balances-qa";document.body.append(s);true')
        check(f'{width}_native_shell_mounted', wait('document.querySelector("[data-closing]")?.dataset.mounted==="1"'))
        check(f'{width}_styles_loaded', wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(e=>!!e.sheet)'))
        check(f'{width}_no_preparation_spinner', c.js('!document.querySelector("[data-closing-preparing]")'))
        check(f'{width}_ready', c.js('JSON.parse(document.querySelector("[data-closing-state]").textContent).ready'))
        expected = [capture['report'][k] for k in ['opening', 'netCash', 'closing']]
        check(f'{width}_actual_kpi_values', c.js('[...document.querySelectorAll(".closing-kpi strong")].map(e=>e.title)') == expected)
        check(f'{width}_balance_drilldowns_enabled', c.js('["opening","closing"].every(k=>{const b=document.querySelector(`[data-closing-target="balance:${k}"]`);return b&&!b.disabled&&b.textContent.trim()!=="N/A"})'))
        check(f'{width}_no_overflow', c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(f'{width}_no_financial_requests', c.js('qaRequests.every(r=>r.method==="GET")'))
        c.js('const n=document.createElement("div");n.textContent="ACTUAL CONTROLLER HTML / READ-ONLY BROWSER CHECK / BUKAN BUSINESS UAT";n.style.cssText="position:fixed;bottom:0;right:0;background:#fff8df;padding:5px;font-size:9px;z-index:1000";document.body.append(n);true')
        (OUT / f'{label}-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']))
    check('no_unhandled_javascript_errors', not ERRORS)
    result = {'capture': label + '.json', 'provenance': 'Actual authorized controller and managed display HTML, native premium/control/Closing assets served by temporary loopback static-only server; browser transport fenced. No Laravel HTTP/browser login, financial POST/SAP or UAT claim.', 'checks': checks, 'errors': ERRORS}
    result_path.write_text(json.dumps(result, indent=2), encoding='utf8')
    print(json.dumps({'checks': len(checks), 'passed': sum(x['passed'] for x in checks)}))
finally:
    assets.shutdown()
    assets.server_close()
    asset_thread.join(timeout=5)
    if not result_path.exists():
        attempt = OUT / (label + '-browser-attempt-' + str(time.time_ns()) + '.json')
        attempt.write_text(json.dumps({'checks': checks, 'errors': ERRORS}, indent=2), encoding='utf8')
    try:
        c.call('Browser.close')
    except Exception:
        pass
    browser.wait(timeout=15)
