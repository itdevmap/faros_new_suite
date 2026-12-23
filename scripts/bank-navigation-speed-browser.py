"""Browser verification of synthetic Blade exports; no live endpoints or business POST."""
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
from urllib.parse import urlparse, parse_qs
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
FIXTURES = Path(tempfile.gettempdir()) / 'faros-bank-navigation-visual'
OUT = ROOT / 'docs/evidence/bank-navigation-speed/2026-12-22'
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
        parsed = urlparse(self.path)
        if parsed.path not in ['/bank', '/workspace/bank']:
            return super().do_GET()
        tab = parse_qs(parsed.query).get('tab', ['Matching'])[0]
        fixture = 'bank' if tab == 'Bank-to-GL' else 'findings' if tab in ['Selisih & Issue', 'Temuan'] else 'matching'
        html = (FIXTURES / (fixture + '.html')).read_text(encoding='utf8')
        html = re.sub(r'<script\b(?![^>]*data-sidebar-state)[^>]*>.*?</script>', '', html, flags=re.S)
        html = re.sub(r'https?://(?:localhost|127\.0\.0\.1)(?::\d+)?', '', html)
        html = re.sub(r'(<meta name="csrf-token" content=")[^"]*', r'\1REDACTED', html)
        html += '<script type="module">import {mount} from "/js/control-v3.js"; await mount(document.querySelector("#premium-shell")); window.bankReady=true;</script>'
        self.send_response(200)
        self.send_header('Content-Type', 'text/html; charset=utf-8')
        self.end_headers()
        self.wfile.write(html.encode())


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-bank-navigation-browser-'))
browser = subprocess.Popen([r'C:/Program Files/Google/Chrome/Application/chrome.exe', '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
checks = []
try:
    for _ in range(200):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('Chrome startup failed')
    c = CDP(next(p['webSocketDebuggerUrl'] for p in json.load(urllib.request.urlopen('http://127.0.0.1:' + port + '/json')) if p['type'] == 'page'))
    c.call('Page.enable')
    c.call('Runtime.enable')

    def ready(selector):
        for _ in range(120):
            if c.js('window.bankReady===true && !!document.querySelector(' + json.dumps(selector) + ')'):
                return
            time.sleep(.1)
        raise AssertionError('Page did not load: ' + selector)

    for width in [1366, 1024, 390]:
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 768, 'deviceScaleFactor': 1, 'mobile': False})
        c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/workspace/bank?tab=Matching'})
        ready('[data-matching-findings-link]')
        check = {'width': width, 'matchingOverflow': c.js('document.documentElement.scrollWidth>innerWidth+1')}
        checks.append(check)
        assert not check['matchingOverflow'], check
        c.js('document.querySelector("[data-bank-matched-relations]").scrollIntoView({block:"start"})')
        (OUT / ('matching-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
        before = c.js('performance.getEntriesByType("resource").length')
        c.js('document.querySelector(".wb-relations-dialog").previousElementSibling.querySelector("[data-control-dialog]").click()')
        check['detail'] = c.js('''(()=>{const d=document.querySelector('.wb-relations-dialog[open]');return {open:!!d,lines:d?.querySelectorAll('[data-matching-journal-lines] tbody tr').length,invoice:d?.textContent.includes('Invoice AP #26110001'),payment:d?.textContent.includes('OP #26120001'),overflow:d?d.scrollWidth>d.clientWidth+1:true}})()''')
        check['detailExtraRequests'] = c.js('performance.getEntriesByType("resource").length') - before
        d = check['detail']
        assert d['open'] and d['lines'] >= 2 and d['invoice'] and d['payment'] and not d['overflow'] and check['detailExtraRequests'] == 0, check
        (OUT / ('matching-detail-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
        c.call('Input.dispatchKeyEvent', {'type': 'keyDown', 'key': 'Escape', 'code': 'Escape', 'windowsVirtualKeyCode': 27})
        c.call('Input.dispatchKeyEvent', {'type': 'keyUp', 'key': 'Escape', 'code': 'Escape', 'windowsVirtualKeyCode': 27})
        check['escapeCloses'] = c.js('!document.querySelector(".wb-relations-dialog[open]")')
        assert check['escapeCloses'], check
        c.js('window.bankReady=false;document.querySelector("[data-matching-findings-link]").click()')
        ready('[data-bank-findings-context]')
        check['findingContext'] = c.js('new URL(location.href).searchParams.has("bank_transaction_id") && document.querySelector("[data-bank-findings-context]").textContent.includes("Kembali ke Matching")')
        check['findingsOverflow'] = c.js('document.documentElement.scrollWidth>innerWidth+1')
        assert check['findingContext'] and not check['findingsOverflow'], check
        (OUT / ('findings-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
        transaction = c.js('new URL(location.href).searchParams.get("bank_transaction_id")')
        c.js('window.bankReady=false;document.querySelector("[data-bank-findings-context] a").click()')
        ready('[data-matching-findings-link]')
        check['backToSameMutation'] = c.js('new URL(location.href).searchParams.get("bank_transaction_id")') == transaction
        assert check['backToSameMutation'], check
    print(json.dumps({'status': 'PASS', 'viewports': len(checks), 'bidirectionalNavigation': True, 'nativeDetails': True}))
finally:
    (OUT / 'browser.json').write_text(json.dumps({'provenance': 'Chrome with isolated synthetic Blade exports and real local assets/control dialog handler. POST disabled, no operational business actions.', 'checks': checks}, indent=2), encoding='utf8')
    subprocess.run(['taskkill', '/PID', str(browser.pid), '/T', '/F'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    server.shutdown()
