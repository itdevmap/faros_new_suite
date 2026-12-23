"""Render matching/allocation QA with isolated Blade exports and real assets.

Exports come from BankMatchingCompletionTest. POST is disabled and business
scripts are stripped, so rendering cannot modify operational financial data.
"""
import ast
import base64
import json
from pathlib import Path
import re
import subprocess
import tempfile
import threading
import time
import urllib.request
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
FIXTURE = Path(tempfile.gettempdir()) / 'faros-matching-complete-visual/matched.html'
OUT = ROOT / 'docs/evidence/bank-matching-completion/2026-12-22'
OUT.mkdir(parents=True, exist_ok=True)
REQUESTS, ERRORS = [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())


class Handler(SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(ROOT / 'faros-app/public'), **kwargs)

    def log_message(self, *args):
        pass

    def handle(self):
        try:
            super().handle()
        except (BrokenPipeError, ConnectionResetError):
            pass

    def do_POST(self):
        self.send_error(405)

    def do_GET(self):
        if self.path.split('?')[0] != '/bank':
            super().do_GET()
            return
        html = FIXTURE.read_text(encoding='utf8')
        html = re.sub(r'<script\b(?![^>]*data-sidebar-state)[^>]*>.*?</script>', '', html, flags=re.S)
        html = re.sub(r'https?://(?:127\.0\.0\.1|localhost)(?::\d+)?', '', html)
        html = re.sub(r'(<meta name="csrf-token" content=")[^"]*', r'\1REDACTED', html)
        self.send_response(200)
        self.send_header('Content-Type', 'text/html; charset=utf-8')
        self.end_headers()
        self.wfile.write(html.encode('utf8'))


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-matching-complete-browser-'))
browser = subprocess.Popen([r'C:/Program Files/Google/Chrome/Application/chrome.exe', '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
results = []
try:
    for _ in range(300):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('QA Chrome startup failed')
    c = CDP(next(page['webSocketDebuggerUrl'] for page in json.load(urllib.request.urlopen('http://127.0.0.1:' + port + '/json')) if page['type'] == 'page'))
    c.call('Page.enable')
    c.call('Runtime.enable')
    for width in [1366, 1024, 390]:
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 940, 'deviceScaleFactor': 1, 'mobile': False})
        c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/bank'})
        for _ in range(100):
            if c.js('document.readyState==="complete" && !!document.querySelector("[data-bank-matching-complete]")'):
                break
            time.sleep(.1)
        check = c.js("""(()=>{const allocation=document.querySelector('[data-bank-allocation-breakdown]');return {
            completion:document.querySelector('[data-bank-matching-complete]').textContent.trim(),
            allocationStatus:allocation.querySelector('[data-bank-allocation-review-status]').textContent.trim(),
            reviewInAllocation:!!allocation.querySelector('[data-bank-allocation-review]'),
            allocationAmounts:allocation.querySelectorAll('.faros-amount').length,
            oldDraftActions:document.querySelectorAll('[data-bank-accept-draft]').length,
            draftButtons:[...document.querySelectorAll('button')].filter(x=>/draft/i.test(x.textContent)).length,
            overflow:document.documentElement.scrollWidth>innerWidth+1
        }})()""")
        check['width'] = width
        results.append(check)
        assert check['completion'] == 'Terproses otomatis. Pencocokan selesai.', check
        assert check['allocationStatus'] == 'Perlu review' and check['reviewInAllocation'] and check['allocationAmounts'] >= 3, check
        assert check['oldDraftActions'] == 0 and check['draftButtons'] == 0 and not check['overflow'], check
        c.js("document.querySelector('[data-bank-matching-complete]').scrollIntoView({block:'start'})")
        (OUT / ('matching-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
    print(json.dumps({'status': 'PASS', 'viewports': len(results), 'matching': 'completed', 'allocation': 'needs-review', 'draft_actions': 0}))
finally:
    (OUT / 'browser.json').write_text(json.dumps({'provenance': 'Native Chrome rendering actual Blade from isolated Testing synthetic fixture; real local CSS, business scripts disabled. No operational business data or financial writes.', 'checks': results}, indent=2), encoding='utf8')
    subprocess.run(['taskkill', '/PID', str(browser.pid), '/T', '/F'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    server.shutdown()
