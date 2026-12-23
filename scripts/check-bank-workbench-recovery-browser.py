"""Native Chrome regression of synthetic matching request failures; no business HTTP calls."""
import ast
import json
import os
from pathlib import Path
import subprocess
import tempfile
import threading
import time
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/bank-request-recovery/2026-12-22'
OUT.mkdir(parents=True, exist_ok=True)
REQUESTS, ERRORS = [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<existing-cdp>', 'exec'))

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        allowed = {'/scripts/test-bank-workbench-recovery.mjs', '/faros-app/public/js/bank-workbench.js'}
        if self.path == '/':
            body = b'<html><body>Testing synthetic request recovery<script type="module" src="/scripts/test-bank-workbench-recovery.mjs"></script></body></html>'
            content_type = 'text/html'
        elif self.path in allowed:
            body = (ROOT / self.path.lstrip('/')).read_bytes()
            content_type = 'text/javascript'
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header('Content-Type', content_type + '; charset=utf-8')
        self.send_header('Cache-Control', 'no-store')
        self.end_headers()
        self.wfile.write(body)

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-request-recovery-owned-'))
chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
browser = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
try:
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json', timeout=5))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    cdp.call('Page.enable')
    cdp.call('Runtime.enable')
    cdp.call('Page.navigate', {'url': f'http://127.0.0.1:{server.server_port}/'})
    output = None
    for _ in range(100):
        output = cdp.js('window.__recoveryResults || null')
        if output:
            break
        time.sleep(.1)
    if not output:
        raise RuntimeError('Browser regression did not finish')
    output['javascript_errors'] = ERRORS
    (OUT / 'browser.json').write_text(json.dumps(output, indent=2), encoding='utf8')
    print(json.dumps(output))
    if output['passed'] != output['tests'] or ERRORS:
        raise RuntimeError('Browser regression failed')
finally:
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
    server.shutdown()
