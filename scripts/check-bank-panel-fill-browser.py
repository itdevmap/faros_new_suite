"""Synthetic DOM + real CSS order; owned Chromium, no application requests or financial actions."""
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
OUT = ROOT / 'docs/evidence/bank-local-display/2026-12-23'
OUT.mkdir(parents=True, exist_ok=True)
REQUESTS, ERRORS = [], []
source = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in source.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<owned-cdp>', 'exec'))
styles = ['faros', 'premium', 'responsive-workspace', 'dashboard-v3', 'workspace-geometry', 'workspace-spacing', 'bank-v3', 'control-v3', 'operations-v3', 'workspace-parity', 'canonical-pages', 'workspace-shell', 'reconciliation-v2', 'bank-workspace', 'bank-workbench']
rows = ''.join(f'<tr><td>23 Des 2026</td><td><a class="wb-transaction-link" href="#">Mutasi pengujian {i:02}</a></td><td>IDR 504.425</td><td><span class="wb-status green">Matched</span></td><td><a href="#">Buka</a></td></tr>' for i in range(1, 51))
html = ('<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1">' + ''.join(f'<link rel="stylesheet" href="/css/{name}.css">' for name in styles) + '</head><body class="premium-page"><div id="premium-shell" class="v3-dashboard v3-control v3-operations"><aside class="v3-sidebar">FAROS · QA</aside><div class="v3-workspace"><main class="v3-main"><div class="bank-workspace"><h1>Rekonsiliasi Bank · QA</h1><div class="wb-grid"><section class="wb-card wb-list"><header class="wb-card-header"><div><h2>Daftar Mutasi Bank</h2><p>50 mutasi · Synthetic QA</p></div><button class="control-button">Impor Mutasi</button></header><form class="wb-search"><label><input placeholder="Cari mutasi"></label><label><select><option>Semua status</option></select></label><button class="control-button">Terapkan</button></form><details class="canonical-source-filters"><summary>Rekening &amp; aturan</summary><p>Pengaturan QA</p></details><div class="control-scroll wb-table-wrap workspace-compact-scroll" tabindex="0"><table data-bank-transactions><thead><tr><th>Tanggal</th><th>Deskripsi Mutasi</th><th>Nominal</th><th>Status</th><th>Bukti Dokumen</th></tr></thead><tbody>' + rows + '</tbody></table></div><footer class="wb-list-footer"><span>1–50 dari 50</span><nav>1 2 3</nav><form><select><option>50/halaman</option></select><button class="control-button">Ubah</button></form></footer></section><section class="wb-card wb-detail"><header class="wb-card-header"><h2>Detail Mutasi Bank</h2></header><div class="wb-box"><h3>Hasil Alokasi SAP</h3><p>Data simulasi untuk pemeriksaan geometri.</p></div></section></div></div></main></div></div></body></html>').encode('utf-8')

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        if self.path == '/':
            body, mime = html, 'text/html; charset=utf-8'
        elif self.path in {f'/css/{name}.css' for name in styles}:
            body, mime = (ROOT / 'faros-app/public' / self.path.lstrip('/')).read_bytes(), 'text/css'
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header('Content-Type', mime)
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-panel-fill-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
geometry = []
try:
    for _ in range(400):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            if browser.poll() is not None:
                raise RuntimeError('Owned Chromium exited before DevTools became ready.')
            time.sleep(.1)
    else:
        raise RuntimeError('Owned Chromium did not become ready within 40 seconds.')
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    for method in ['Page.enable', 'Runtime.enable']:
        cdp.call(method)
    for width, height in [(1366, 768), (1440, 900), (1920, 1080), (1024, 768), (390, 844)]:
        cdp.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': False})
        cdp.call('Page.navigate', {'url': f'http://127.0.0.1:{server.server_port}/'})
        for _ in range(100):
            if cdp.js('document.readyState === "complete" && !!document.querySelector(".wb-table-wrap")'):
                break
            time.sleep(.05)
        g = cdp.js('''(()=>{const rect=s=>{const r=document.querySelector(s).getBoundingClientRect();return {top:r.top,bottom:r.bottom,height:r.height,width:r.width}};const t=document.querySelector('.wb-table-wrap'),f=document.querySelector('.wb-list-footer');t.scrollTop=t.scrollHeight;return {list:rect('.wb-list'),detail:rect('.wb-detail'),table:rect('.wb-table-wrap'),footer:rect('.wb-list-footer'),last:rect('tbody tr:last-child'),gap:f.getBoundingClientRect().top-t.getBoundingClientRect().bottom,maxHeight:getComputedStyle(t).maxHeight,maxBlockSize:getComputedStyle(t).maxBlockSize,pageOverflow:document.documentElement.scrollWidth>innerWidth+1}})()''')
        g.update(width=width, viewport_height=height)
        geometry.append(g)
        cdp.js("document.querySelector('.wb-table-wrap').scrollTop=0;true")
        if width in [1366, 390]:
            (OUT / f'panel-{width}.png').write_bytes(base64.b64decode(cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': True})['data']))
    checks = []
    for g in geometry:
        checks.extend([
            {'name': f"{g['width']}_rows_fill_to_footer", 'passed': abs(g['gap']) <= 1},
            {'name': f"{g['width']}_compact_cap_removed", 'passed': g['maxBlockSize'] == 'none'},
            {'name': f"{g['width']}_last_row_reachable", 'passed': g['last']['bottom'] <= g['table']['bottom'] + 2},
            {'name': f"{g['width']}_no_page_horizontal_clipping", 'passed': not g['pageOverflow']},
            {'name': f"{g['width']}_footer_within_panel", 'passed': g['footer']['bottom'] <= g['list']['bottom'] + 1},
        ])
        if g['width'] > 1100:
            checks.append({'name': f"{g['width']}_adjacent_panels_equal_height", 'passed': abs(g['list']['height'] - g['detail']['height']) <= 1})
    checks.append({'name': 'no_browser_errors', 'passed': not ERRORS})
    result = {'scope': 'Synthetic HTML and current real stylesheets; no application JS, database or business endpoints.', 'checks': checks, 'geometry': geometry, 'errors': ERRORS}
    (OUT / 'panel-geometry.json').write_text(json.dumps(result, indent=2), encoding='utf-8')
    print(json.dumps(result))
    if not all(check['passed'] for check in checks):
        raise RuntimeError('Panel geometry check failed; inspect panel-geometry.json.')
finally:
    server.shutdown()
    server.server_close()
    browser.terminate()
    try:
        browser.wait(timeout=5)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=5)
