"""Verify AR/AP initial active period and manual analysis using synthetic Blade exports.

Exports come from DocumentActivePeriodTest. POST is disabled and business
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
FIXTURES = Path(tempfile.gettempdir()) / 'faros-active-period-visual'
OUT = ROOT / 'docs/evidence/document-active-period/2026-12-22'
OUT.mkdir(parents=True, exist_ok=True)
POSTS = []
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
        POSTS.append(self.path)
        self.send_error(405)

    def do_GET(self):
        if self.path.split('?')[0] not in ['/ar', '/ap']:
            super().do_GET()
            return
        html = (FIXTURES / (self.path.split('?')[0][1:] + '-initial.html')).read_text(encoding='utf8')
        html = re.sub(r'<script\b(?![^>]*data-sidebar-state)[^>]*>.*?</script>', '', html, flags=re.S)
        html = re.sub(r'https?://(?:127\.0\.0\.1|localhost)(?::\d+)?', '', html)
        html = re.sub(r'(<meta name="csrf-token" content=")[^"]*', r'\1REDACTED', html)
        html += '<script type="module">import {mount} from "/js/control-v3.js"; await mount(document.querySelector("#premium-shell")); window.activePeriodReady=true;</script>'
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
    for module in ['ar', 'ap']:
        for width in [1366, 1024, 390]:
            c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 768, 'deviceScaleFactor': 1, 'mobile': False})
            c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/' + module})
            for _ in range(150):
                if c.js('window.activePeriodReady===true && document.readyState==="complete"'):
                    break
                time.sleep(.1)
            check = c.js("""(()=>{const p=document.querySelector('header [data-workspace-period]'),f=document.querySelector('[data-document-analysis-start]');return {
                selectedMonth:p.querySelector('summary').textContent.trim().replace(/\s+/g,' '),
                monthMode:p.querySelector('[name=period_mode]:checked').value,
                from:p.querySelector('[name=from]').value,to:p.querySelector('[name=to]').value,
                analysisFrom:f.querySelector('[name=analysis_from]').value,
                analysisTo:f.querySelector('[name=analysis_to]').value,
                manual:f.method==='post' && !!f.querySelector('button[type=submit]'),
                choosePeriodMessage:document.body.textContent.includes('Pilih tanggal melalui Periode di header'),
                overflow:document.documentElement.scrollWidth>innerWidth+1
            }})()""")
            check.update(module=module,width=width)
            results.append(check)
            assert 'November 2026' in check['selectedMonth'] and check['monthMode']=='month',check
            assert check['from']=='2026-11-01' and check['to']=='2026-11-30',check
            assert check['analysisFrom']=='2026-11-01' and check['analysisTo']=='2026-11-02',check
            assert check['manual'] and not check['choosePeriodMessage'] and not check['overflow'],check
            assert not POSTS,POSTS
            (OUT/(module+'-initial-'+str(width)+'.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png'})['data']))
    print(json.dumps({'status':'PASS','checks':len(results),'initialMonthApplied':True,'automaticAnalysisPosts':len(POSTS)}))

finally:
    (OUT / 'browser.json').write_text(json.dumps({'provenance': 'Native Chrome rendering AR/AP Blade exports from isolated Testing synthetic fixture; actual CSS and production control module mounted. No operational data; POST requests recorded and denied.', 'checks': results}, indent=2), encoding='utf8')
    subprocess.run(['taskkill', '/PID', str(browser.pid), '/T', '/F'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    server.shutdown()
