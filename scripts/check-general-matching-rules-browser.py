"""Render HTTP-produced QA Blade with local assets; no sessions or financial requests."""
import ast
import base64
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import threading
import time
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/general-matching-rules/2026-12-22'
PUBLIC = ROOT / 'faros-app/public'
HTML = Path(tempfile.gettempdir()) / 'faros-general-rules-20261222/rules.html'
REQUESTS, ERRORS = [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<existing-cdp>', 'exec'))

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        if self.path == '/':
            text = re.sub(r'<script\b[^>]*>.*?</script>', '', HTML.read_text(encoding='utf8'), flags=re.S | re.I)
            text = re.sub(r'(href|src)="https?://[^/\"]+(/(?:css|images|assets|fonts)/[^\"]*)"', r'\1="\2"', text)
            text = re.sub(r'(<input[^>]*name="_token"[^>]*value=")[^"]*', r'\1', text)
            body, content_type = text.encode('utf8'), 'text/html'
        else:
            target = (PUBLIC / self.path.split('?')[0].lstrip('/')).resolve()
            types = {'.css': 'text/css', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.woff2': 'font/woff2'}
            if not target.is_relative_to(PUBLIC.resolve()) or target.suffix not in types or not target.is_file():
                self.send_error(404)
                return
            body, content_type = target.read_bytes(), types[target.suffix]
        self.send_response(200)
        self.send_header('Content-Type', content_type)
        self.end_headers()
        self.wfile.write(body)

if not HTML.is_file():
    raise RuntimeError('Run the QA feature test with FAROS_GENERAL_RULES_HTML_DIR before browser checks')
server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-general-rules-owned-'))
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
    for _ in range(100):
        if cdp.js('document.readyState === "complete" && !!document.querySelector("[data-bank-rules]")'):
            break
        time.sleep(.1)
    output = {'scope': 'HTTP-rendered synthetic QA Blade, scripts disabled; native Chrome with local production CSS; not financial UAT', 'checks': []}
    for width in [1440, 390]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 1100, 'deviceScaleFactor': 1, 'mobile': False})
        cdp.js('document.querySelector("[data-bank-rules] details").open = true; true')
        time.sleep(.2)
        checks = cdp.js('''({form: !!document.querySelector('[name="grouping[max_components]"]'),
            dateRange: !!document.querySelector('[name="grouping[date_tolerance_days]"]'),
            shapes: document.querySelectorAll('[type=checkbox][name^="grouping["]').length === 3,
            proof: document.querySelector('[name="grouping[auto_match_evidence]"]').options.length === 3,
            noOverflow: document.documentElement.scrollWidth <= innerWidth + 1,
            styles: Array.from(document.styleSheets).length > 0,
            noSqlError: !document.body.innerText.includes('SQLSTATE')})''')
        output['checks'].append({'width': width, **checks})
        png = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']
        (OUT / f'rules-{width}.png').write_bytes(base64.b64decode(png))
    output['javascript_errors'] = ERRORS
    (OUT / 'browser.json').write_text(json.dumps(output, indent=2), encoding='utf8')
    print(json.dumps(output))
    assert all(all(value for key, value in check.items() if key != 'width') for check in output['checks']) and not ERRORS
finally:
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
    server.shutdown()
