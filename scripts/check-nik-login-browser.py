"""Check actual QA Blade with current CSS/JS on a static loopback server; no application writes."""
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
FIXTURES = ROOT / 'faros-app/storage/app/private/runtime/nik-browser'
OUT = ROOT / 'docs/evidence/nik-login/2026-12-24'
PUBLIC = ROOT / 'faros-app/public'
REQUESTS, ERRORS = [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<owned-cdp>', 'exec'))


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        path = urllib.parse.urlsplit(self.path).path
        if path in ['/login', '/users']:
            file = FIXTURES / ('login.synthetic.html' if path == '/login' else 'users.synthetic.html')
        else:
            file = (PUBLIC / path.lstrip('/')).resolve()
            if not file.is_relative_to(PUBLIC.resolve()) or file.suffix not in ['.css', '.js', '.svg', '.png', '.woff2', '.woff', '.ico']:
                self.send_error(404)
                return
        if not file.is_file():
            self.send_error(404)
            return
        body = file.read_bytes()
        if path in ['/login', '/users']:
            # All assets stay on this owned static server; forms are never submitted.
            body = re.sub(rb'https?://[^/"\s]+/(?=(?:css|js)/|favicon\.ico)', b'/', body)
            script = b'<script src="/js/faros.js" defer></script>' if path == '/login' else b'<script type="module">import {mount} from "/js/control-v3.js";const root=document.querySelector("#premium-shell");if(!root)throw Error("Missing QA shell");mount(root).then(()=>window.nikUiReady=true);</script>'
            body = body.replace(b'</body>', script + b'</body>')
        self.send_response(200)
        self.send_header('Content-Type', ('text/javascript' if file.suffix == '.js' else mimetypes.guess_type(str(file))[0] or 'application/octet-stream') + '; charset=utf-8')
        self.end_headers()
        self.wfile.write(body)


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-nik-browser-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
checks = []
try:
    deadline = time.monotonic() + 45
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
    for width, height in [(1366, 768), (390, 844)]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': False})
        for page in ['login', 'users']:
            cdp.call('Page.navigate', {'url': f'http://127.0.0.1:{server.server_port}/{page}'})
            for _ in range(160):
                if cdp.js('document.readyState==="complete" && ' + ('!!document.querySelector("#nik")' if page == 'login' else 'window.nikUiReady===true')):
                    break
                time.sleep(.05)
            else:
                raise RuntimeError('QA page startup timeout: ' + page)
            if page == 'login':
                result = cdp.js('''(()=>{const n=document.querySelector('#nik'),p=document.querySelector('#password'),f=n.form;
                    const initial=n.value==='' && p.value==='';n.value='00019-QA';p.value='SyntheticPassword421!';const valid=f.checkValidity();
                    p.value='';return {nik_text_field:n.type==='text' && n.name==='nik',username_autocomplete:n.autocomplete==='username',
                    leading_zero:n.value==='00019-QA',nik_accepts_employee_code:valid,empty_password_blocked:!f.checkValidity(),
                    no_prepopulated_credentials:initial,transition_help:document.body.textContent.includes('email sementara'),
                    no_clipping:document.documentElement.scrollWidth<=innerWidth+1,csrf_removed:!document.querySelector('[name="_token"],meta[name="csrf-token"]')};})()''')
            else:
                result = cdp.js('''(()=>{const open=document.querySelector('[data-control-dialog^="user-nik-"]');open.click();
                    const d=document.querySelector('dialog[open]'),input=d?.querySelector('[name="nik"]');
                    const edit=!!d && input.value==='00019-QA' && document.activeElement===input;
                    d.querySelector('[data-control-close]').click();const closed=!d.open;
                    document.querySelector('[data-control-dialog="new-user"]').click();const create=document.querySelector('#new-user'),n=create.querySelector('[name="nik"]');
                    return {edit_dialog_opens_and_focuses:edit,edit_dialog_closes:closed,new_user_dialog_opens:create.open,
                    new_user_nik_required:n.required && n.type==='text' && n.maxLength===64,
                    create_dialog_within_screen:create.getBoundingClientRect().right<=innerWidth+1,
                    no_page_clipping:document.documentElement.scrollWidth<=innerWidth+1,
                    no_csrf_tokens:!document.querySelector('[name="_token"],meta[name="csrf-token"]')};})()''')
            checks.extend({'name': f'{width}_{page}_{key}', 'passed': value} for key, value in result.items())
            (FIXTURES / f'{page}-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': True})['data']))
    checks.append({'name': 'no_browser_errors', 'passed': not ERRORS})
    checks.append({'name': 'static_loopback_requests_only', 'passed': all(urllib.parse.urlsplit(url).hostname == '127.0.0.1' and urllib.parse.urlsplit(url).port == server.server_port for url in REQUESTS if url.startswith('http'))})
    output = {'scope': 'Actual isolated synthetic QA Blade with current CSS and real login/admin JS. Static loopback server; no authenticated browser session or form submission. HTTP authentication, CSRF and identity changes are covered separately by feature tests. Screenshots remain in ignored private runtime storage.', 'checks': checks, 'errors': ERRORS}
    (OUT / 'browser.json').write_text(json.dumps(output, indent=2), encoding='utf-8')
    print(json.dumps({'checks': len(checks), 'passed': all(c['passed'] for c in checks), 'failed': [c['name'] for c in checks if not c['passed']]}))
    if not all(c['passed'] for c in checks):
        raise RuntimeError('NIK browser checks failed')
finally:
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
    server.shutdown()
