"""Verify complete Bank-to-GL text and native dialogs with isolated Blade exports.

Exports come from BankGlAnalysisTest. POST is disabled and business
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
FIXTURE = Path(tempfile.gettempdir()) / 'faros-gl-full-text-visual/bank.html'
OUT = ROOT / 'docs/evidence/bank-gl-full-text/2026-12-22'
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
        html += '<script type="module">import {mount} from "/js/control-v3.js"; await mount(document.querySelector("#premium-shell")); window.compactReady=true;</script>'
        self.send_response(200)
        self.send_header('Content-Type', 'text/html; charset=utf-8')
        self.end_headers()
        self.wfile.write(html.encode('utf8'))


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-gl-compact-browser-'))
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
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 768, 'deviceScaleFactor': 1, 'mobile': False})
        c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/bank'})
        for _ in range(150):
            if c.js('document.readyState==="complete" && window.compactReady===true'):
                break
            time.sleep(.1)
        check = c.js("""(()=>{const box=document.querySelector('[data-gl-scroll=\"pairs\"]');const rows=[...box.querySelectorAll('.bank-gl-trace-row')];const height=rows[0].getBoundingClientRect().height;const boundary=box.getBoundingClientRect();return {
            rowHeight:height,visibleRows:rows.filter(r=>{const b=r.getBoundingClientRect();return b.top>=boundary.top&&b.bottom<=boundary.bottom}).length,
            panelHeight:boundary.height,rows:rows.length,
            inlineDropdowns:box.querySelectorAll('details').length,
            dialogTargets:[...box.querySelectorAll('[data-control-dialog]')].every(b=>!!document.getElementById(b.getAttribute('aria-controls'))),
            noTruncation:[...box.querySelectorAll('.bank-gl-mutation-description,.bank-gl-journal-memo,.bank-gl-source-documents li')].every(e=>{const s=getComputedStyle(e);return s.textOverflow!=='ellipsis'&&!parseInt(s.webkitLineClamp,10)&&e.scrollHeight<=e.clientHeight+1&&e.scrollWidth<=e.clientWidth+1}),
            allReferences:rows.every(row=>{const trigger=row.querySelector('[data-control-dialog]');const dialog=trigger&&document.getElementById(trigger.getAttribute('aria-controls'));return JSON.stringify([...row.querySelectorAll('.bank-gl-source-documents li')].map(e=>e.textContent.trim()))===JSON.stringify([...dialog?.querySelectorAll('.bank-gl-dialog-documents li')||[]].map(e=>e.textContent.trim()))}),
            overflow:document.documentElement.scrollWidth>innerWidth+1
        }})()""")
        check['width'] = width
        results.append(check)
        assert check['rows'] >= 20 and check['inlineDropdowns'] == 0 and check['dialogTargets'] and not check['overflow'] and check['noTruncation'] and check['allReferences'], check
        if width >= 1024:
            assert check['panelHeight'] <= 400, check
        c.js("document.querySelector('#bank-gl-trace').scrollIntoView({block:'start'})")
        (OUT / ('compact-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
        resources_before = c.js('performance.getEntriesByType("resource").length')
        c.js("document.querySelector('[data-gl-row-pairs] [data-control-dialog]').click()")
        detail = c.js("""(()=>{const d=document.querySelector('.bank-gl-trace-dialog[open]');return {open:!!d,lines:d?.querySelectorAll('.bank-gl-detail-table tbody tr').length,account:d?.textContent.includes('AR_GL') || d?.textContent.includes('AP_GL'),hasAllReferences:d?.textContent.includes('DP AR #3030'),overflow:d?d.scrollWidth>d.clientWidth+1:true}})()""")
        check['detail'] = detail
        check['detailExtraRequests'] = c.js('performance.getEntriesByType("resource").length') - resources_before
        assert check['detailExtraRequests'] == 0, check
        assert detail['open'] and detail['lines'] >= 2 and detail['account'] and detail['hasAllReferences'] and not detail['overflow'], check
        (OUT / ('detail-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
        c.js("document.querySelector('.bank-gl-trace-dialog[open] [data-control-close]').click()")
        assert not c.js("!!document.querySelector('.bank-gl-trace-dialog[open]')"), check
        c.js("document.querySelector('[data-gl-row-pairs] [data-control-dialog]').focus();document.activeElement.click()")
        c.call('Input.dispatchKeyEvent', {'type':'keyDown','key':'Escape','code':'Escape','windowsVirtualKeyCode':27})
        c.call('Input.dispatchKeyEvent', {'type':'keyUp','key':'Escape','code':'Escape','windowsVirtualKeyCode':27})
        time.sleep(.1)
        check['escapeRestoresFocus'] = c.js("!document.querySelector('.bank-gl-trace-dialog[open]') && document.activeElement.hasAttribute('data-control-dialog')")
        assert check['escapeRestoresFocus'], check
    print(json.dumps({'status': 'PASS', 'viewports': len(results), 'unclipped_text': True, 'native_dialogs': True}))
finally:
    (OUT / 'browser.json').write_text(json.dumps({'provenance': 'Native Chrome rendering Blade from isolated synthetic Testing fixture repeated to 20 rows with long descriptions to verify wrapping; real CSS and production control-v3 dialog handler. Backend POST disabled. No operational financial changes.', 'checks': results}, indent=2), encoding='utf8')
    subprocess.run(['taskkill', '/PID', str(browser.pid), '/T', '/F'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    server.shutdown()
