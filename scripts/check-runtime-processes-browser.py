"""Synthetic QA Blade + real control JS, static loopback API simulation; never starts app processes."""
import ast
import base64
import json
import mimetypes
import os
from pathlib import Path
import re
import subprocess
import tempfile
import threading
import time
import urllib.parse
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
FIXTURES = ROOT / 'faros-app/storage/app/private/runtime/process-controls-browser'
OUT = ROOT / 'docs/evidence/runtime-controls/2026-12-24'
PUBLIC = (ROOT / 'faros-app/public').resolve()
REQUESTS, ERRORS, CHECKS = [], [], []
STATES, CALLS = {}, []
NAMES = {'intake': 'Dokumen', 'sap': 'SAP', 'reconciliation': 'Rekonsiliasi', 'scheduler': 'Scheduler FAROS'}
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<owned-cdp>', 'exec'))


def payload():
    return {'checked_at': 'Synthetic QA status', 'processes': {kind: {
        'name': name, 'state': STATES.get(kind, 'stopped'),
        'running': STATES.get(kind) == 'running',
        'label': {'starting': 'Sedang diaktifkan', 'running': 'Aktif', 'stopping': 'Menyelesaikan pekerjaan', 'paused': 'Dinonaktifkan'}.get(STATES.get(kind), 'Tidak aktif'),
        'can_start': STATES.get(kind, 'stopped') in ['stopped', 'paused'],
        'can_stop': STATES.get(kind) not in ['paused', 'stopping'],
    } for kind, name in NAMES.items()}}


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def send_json(self, data, status=200):
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.end_headers()
        self.wfile.write(json.dumps(data).encode())

    def do_POST(self):
        self.rfile.read(int(self.headers.get('Content-Length', 0)))
        path = urllib.parse.urlsplit(self.path).path
        match = re.fullmatch('/system/processes/(intake|sap|reconciliation|scheduler)/(start|stop)', path)
        if not match:
            self.send_error(404)
            return
        kind, action = match.groups()
        CALLS.append([kind, action])
        STATES[kind] = 'starting' if action == 'start' else 'stopping'
        self.send_json(payload())

    def do_GET(self):
        path = urllib.parse.urlsplit(self.path).path
        if path == '/system/processes':
            for kind, state in list(STATES.items()):
                STATES[kind] = {'starting': 'running', 'stopping': 'paused'}.get(state, state)
            self.send_json(payload())
            return
        file = FIXTURES / 'processes.synthetic.html' if path == '/' else (PUBLIC / path.lstrip('/')).resolve()
        if path != '/' and (not file.is_relative_to(PUBLIC) or file.suffix not in ['.js', '.css', '.svg', '.png', '.woff2', '.woff', '.ico']):
            self.send_error(404)
            return
        if not file.is_file():
            self.send_error(404)
            return
        body = file.read_bytes()
        if path == '/':
            STATES.clear()
            body = re.sub(rb'https?://[^/"\s]+/(?=(?:css|js|system)/|favicon\.ico)', b'/', body)
            body = body.replace(b'</body>', b'<script type="module">import {mountRuntimeProcesses} from "/js/runtime-processes.js";mountRuntimeProcesses(document.querySelector("#premium-shell"));window.processUiReady=true;</script></body>')
        self.send_response(200)
        self.send_header('Content-Type', ('text/javascript' if file.suffix == '.js' else mimetypes.guess_type(str(file))[0] or 'application/octet-stream') + '; charset=utf-8')
        self.end_headers()
        self.wfile.write(body)


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-process-controls-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
try:
    deadline = time.monotonic() + 40
    while time.monotonic() < deadline:
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json', timeout=2))
            if any(p['type'] == 'page' for p in pages):
                break
        except (OSError, IndexError, TimeoutError):
            time.sleep(.1)
    else:
        raise RuntimeError('Owned Chromium startup timeout')
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)

    def wait_js(expression):
        for _ in range(180):
            if cdp.js(expression):
                return True
            time.sleep(.05)
        return False

    def check(name, value):
        CHECKS.append({'name': name, 'passed': bool(value)})

    for width, height in [(1366, 900), (390, 844)]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': False})
        cdp.call('Page.navigate', {'url': f'http://127.0.0.1:{server.server_port}/'})
        if not wait_js('document.readyState==="complete" && window.processUiReady===true'):
            raise RuntimeError('QA process page did not mount')
        check(f'{width}_four_process_rows', cdp.js('document.querySelectorAll("[data-runtime-row]").length===4'))
        check(f'{width}_eight_action_buttons', cdp.js('document.querySelectorAll("[data-runtime-button]").length===8'))
        check(f'{width}_no_page_clipping', cdp.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(f'{width}_scroll_container_for_table', cdp.js('!!document.querySelector(".sap-process-controls .control-scroll")'))
        cdp.js('window.processMarker="same-document";document.querySelector("[data-runtime-row=sap] [data-runtime-button=start]").click()')
        check(f'{width}_start_response_is_starting', wait_js('document.querySelector("[data-runtime-row=sap]").dataset.processState==="starting"'))
        check(f'{width}_poll_confirms_running', wait_js('document.querySelector("[data-runtime-row=sap]").dataset.processState==="running"'))
        check(f'{width}_start_disabled_when_running', cdp.js('document.querySelector("[data-runtime-row=sap] [data-runtime-button=start]").disabled'))
        cdp.js('document.querySelector("[data-runtime-row=sap] [data-runtime-button=stop]").click()')
        check(f'{width}_stop_response_drains', wait_js('document.querySelector("[data-runtime-row=sap]").dataset.processState==="stopping"'))
        check(f'{width}_poll_confirms_paused', wait_js('document.querySelector("[data-runtime-row=sap]").dataset.processState==="paused"'))
        check(f'{width}_resume_enabled_after_stop', cdp.js('!document.querySelector("[data-runtime-row=sap] [data-runtime-button=start]").disabled'))
        check(f'{width}_no_page_reload', cdp.js('window.processMarker==="same-document"'))
        check(f'{width}_no_csrf_in_fixture', cdp.js('!document.querySelector("[name=_token],meta[name=csrf-token]")'))
        (FIXTURES / f'processes-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']))
    check('no_browser_errors', not ERRORS)
    check('only_expected_simulated_actions', CALLS == [['sap', 'start'], ['sap', 'stop'], ['sap', 'start'], ['sap', 'stop']])
    check('owned_static_http_only', all(urllib.parse.urlsplit(url).hostname == '127.0.0.1' and urllib.parse.urlsplit(url).port == server.server_port for url in REQUESTS if url.startswith('http')))
    (OUT / 'browser.json').write_text(json.dumps({'scope': 'Actual synthetic QA Blade/current CSS and real control JS; static loopback API simulation only. No authenticated session, worker launch, financial job or scheduler task. Screenshots remain in ignored private runtime.', 'checks': CHECKS, 'errors': ERRORS}, indent=2), encoding='utf-8')
    print(json.dumps({'checks': len(CHECKS), 'passed': all(c['passed'] for c in CHECKS), 'failed': [c['name'] for c in CHECKS if not c['passed']]}))
    if not all(c['passed'] for c in CHECKS):
        raise RuntimeError('Process browser checks failed')
finally:
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
    server.shutdown()
