"""Actual Blade from isolated QA, live CSS, app scripts stripped; no operational requests."""
import ast
import base64
import json
import mimetypes
import os
import re
from pathlib import Path
import subprocess
import tempfile
import threading
import time
import urllib.parse
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/direct-bank-allocation/2026-12-23'
PUBLIC = ROOT / 'faros-app/public'
REQUESTS, ERRORS = [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<owned-cdp>', 'exec'))

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        path = urllib.parse.urlsplit(self.path).path
        file = (PUBLIC / path.lstrip('/')).resolve()
        if path == '/':
            file = OUT / 'matching.synthetic.html'
        elif not file.is_relative_to(PUBLIC.resolve()) or file.suffix not in ['.css', '.svg', '.png', '.woff2', '.woff', '.ico']:
            self.send_error(404)
            return
        if not file.is_file():
            self.send_error(404)
            return
        body = file.read_bytes()
        if path == '/':
            body = re.sub(rb'https?://[^/"\s]+/(?=favicon\.ico)', b'/', body)
        self.send_response(200)
        self.send_header('Content-Type', (mimetypes.guess_type(str(file))[0] or 'application/octet-stream') + '; charset=utf-8')
        self.end_headers()
        self.wfile.write(body)

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-direct-match-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
checks = []
try:
    for _ in range(400):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('Owned Chromium startup timeout')
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json', timeout=5))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)
    for width, height in [(1366, 768), (1024, 768), (390, 844)]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': False})
        cdp.call('Page.navigate', {'url': f'http://127.0.0.1:{server.server_port}/'})
        for _ in range(200):
            if cdp.js('document.readyState==="complete" && !!document.querySelector(".wb-detail")'):
                break
            time.sleep(.05)
        result = cdp.js('''(()=>{const panel=document.querySelector('.wb-detail');return {
            no_batch:!document.querySelector('#bank-batch-approval'),
            no_review_card:!document.querySelector('#bank-review-approval'),
            no_review_buttons:!document.querySelector('[data-manual-candidate-review], [data-bank-allocation-review], [href*="#bank-review-approval"], [href="#bank-batch-approval"]'),
            matched:panel.querySelector('[data-selected-matching-status]')?.dataset.selectedMatchingStatus==='MATCHED',
            allocation:!!panel.querySelector('[data-bank-allocation-breakdown]') && panel.textContent.includes('200.000'),
            no_page_clipping:document.documentElement.scrollWidth<=innerWidth+1,
            scripts_removed:!document.querySelector('script')
        }})()''')
        checks.extend({'name': str(width) + '_' + key, 'passed': passed} for key, passed in result.items())
        (OUT / f'matching-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': True})['data']))
    checks.append({'name': 'no_browser_errors', 'passed': not ERRORS})
    checks.append({'name': 'only_owned_static_http_requests', 'passed': all(urllib.parse.urlsplit(url).hostname == '127.0.0.1' and urllib.parse.urlsplit(url).port == server.server_port for url in REQUESTS if url.startswith('http'))})
    output = {'scope': 'Actual isolated synthetic QA Blade, application scripts/CSRF removed, current CSS; no login, business request or operational finance action.', 'checks': checks, 'errors': ERRORS}
    (OUT / 'browser.json').write_text(json.dumps(output, indent=2), encoding='utf-8')
    print(json.dumps({'checks': len(checks), 'passed': all(c['passed'] for c in checks), 'failed': [c['name'] for c in checks if not c['passed']]}))
    if not all(c['passed'] for c in checks):
        raise RuntimeError('Direct matching browser checks failed')
finally:
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
    server.shutdown()
    server.server_close()
