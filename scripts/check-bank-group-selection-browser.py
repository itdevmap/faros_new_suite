"""Owned browser + synthetic catalog responses; real operations/editor JS, no business endpoints."""
import ast
import base64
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
OUT = ROOT / 'docs/evidence/group-candidate-selection/2026-12-23'
OUT.mkdir(parents=True, exist_ok=True)
REQUESTS, ERRORS = [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<owned-cdp>', 'exec'))

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        path = self.path.split('?', 1)[0]
        if path == '/':
            body = b'<html><meta charset="utf-8"><style>body{font:14px Segoe UI;background:#e9f8ef;color:#164b3b;padding:24px}main{max-width:940px;background:white;border:1px solid #badccc;border-radius:12px;padding:20px}td,th{padding:10px;border-bottom:1px solid #dcebe1;text-align:left}table{width:100%;border-collapse:collapse}input,button,select{font:inherit;padding:8px;border:1px solid #aed4bc;border-radius:6px;margin:5px;color:#164b3b;background:white}[hidden]{display:none!important}</style><main id="root"></main><script type="module" src="/test.mjs"></script></html>'
            mime = 'text/html'
        elif path == '/test.mjs':
            body, mime = (ROOT / 'scripts/test-bank-group-selection.mjs').read_bytes(), 'text/javascript'
        elif path.startswith('/js/') and path.endswith('.js') and '..' not in path:
            file = ROOT / 'faros-app/public' / path.lstrip('/')
            if not file.is_file():
                self.send_error(404)
                return
            body, mime = file.read_bytes(), 'text/javascript'
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header('Content-Type', mime + '; charset=utf-8')
        self.send_header('Cache-Control', 'no-store')
        self.end_headers()
        self.wfile.write(body)

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-group-selection-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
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
    cdp.call('Page.enable')
    cdp.call('Runtime.enable')
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1280, 'height': 800, 'deviceScaleFactor': 1, 'mobile': False})
    cdp.call('Page.navigate', {'url': f'http://127.0.0.1:{server.server_port}/'})
    for _ in range(200):
        output = cdp.js('window.__groupResults || null')
        if output:
            break
        time.sleep(.1)
    else:
        raise RuntimeError('Group editor browser regression did not finish')
    output['javascript_errors'] = ERRORS
    (OUT / 'browser.json').write_text(json.dumps(output, indent=2), encoding='utf-8')
    cdp.js('if(window.__groupVisual)document.querySelector("#root").outerHTML=window.__groupVisual;true')
    (OUT / 'group-editor.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format': 'png'})['data']))
    print(json.dumps(output))
    if output.get('error') or output['passed'] != output['tests'] or ERRORS:
        raise RuntimeError('Group editor browser regression failed')
finally:
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
    server.shutdown()
    server.server_close()
