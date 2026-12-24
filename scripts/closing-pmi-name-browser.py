"""Native Chrome presentation of actual sanitized PMI Blade; no application mutations or SAP.

Transport is an isolated static replay, not an authenticated HTTP/browser UAT claim.
"""
import ast, base64, functools, http.server, json, os, re, subprocess, tempfile, threading, time, urllib.parse, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-23/pmi-name-mapping-01'
if (OUT/'browser.json').exists(): raise RuntimeError('Preserve existing evidence')
meta = json.loads((OUT/'actual.json').read_text())
if meta['status'] != 'READY': raise RuntimeError('Actual controller not ready')
html = (ROOT/'faros-app/storage/app/private'/meta['private_html']).read_text(encoding='utf8')
html = re.sub(r'<script\b(?![^>]*type=["\']application/json["\'])[^>]*>.*?</script>', '', html, flags=re.S|re.I)

class Handler(http.server.SimpleHTTPRequestHandler):
    def do_GET(self):
        if self.path.startswith('/closing'):
            body = html.replace('http://127.0.0.1:8871', origin).replace('http://127.0.0.1:8872', origin).encode()
            self.send_response(200); self.send_header('Content-Type','text/html; charset=utf-8'); self.end_headers(); self.wfile.write(body)
        elif self.path.split('?',1)[0].endswith(('.css','.js','.png','.svg','.woff','.woff2','.ico')): super().do_GET()
        else: self.send_error(403)
    def log_message(self,*args): pass
    def list_directory(self,path): self.send_error(403)

server = http.server.ThreadingHTTPServer(('127.0.0.1',0), functools.partial(Handler,directory=str(ROOT/'faros-app/public')))
origin = f'http://127.0.0.1:{server.server_port}'
threading.Thread(target=server.serve_forever,daemon=True).start()
tree = ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile = Path(tempfile.mkdtemp(prefix='faros-pmi-pnl-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
REQUESTS, ERRORS, checks = [], [], []
def check(name, value):
    checks.append({'name':name,'pass':bool(value)})
    if not value: raise RuntimeError(name)
try:
    for _ in range(100):
        try: port=(profile/'DevToolsActivePort').read_text().splitlines()[0]; break
        except (OSError,IndexError): time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'))
    c.call('Page.enable'); c.call('Runtime.enable'); c.call('Network.enable')
    for width in [1440,390]:
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
        c.call('Page.navigate',{'url':origin+'/closing?tab=profit-loss&company_ids[]=3&end_month=2026-11'})
        for _ in range(100):
            if c.js('document.readyState==="complete" && !!document.querySelector("[data-closing-pnl-activity]")'): break
            time.sleep(.05)
        prefix=f'{width}_'
        check(prefix+'actual_rows_visible', c.js('document.querySelectorAll("[data-closing-pnl-activity] tbody tr").length')==meta['activity_accounts'])
        check(prefix+'all_activity_categories_resolved', c.js('!!document.querySelector("[data-closing-pnl-categories-complete]") && !document.querySelector("[data-closing-pnl-activity]").textContent.includes("COA belum dipetakan")'))
        check(prefix+'raw_before_closing_label', c.js('document.querySelector("[data-closing-pnl-activity]").textContent.includes("mutasi mentah sebelum pengecualian jurnal penutup")'))
        check(prefix+'financial_kpis_stay_unverified', c.js('[...document.querySelectorAll(".closing-kpi strong")].every(e=>e.textContent==="N/A")'))
        check(prefix+'no_page_overflow', c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        check(prefix+'exact_account_company_period_links', c.js('[...document.querySelectorAll("[data-closing-pnl-activity] a")].every(a=>{const q=new URL(a.href).searchParams;return q.get("tab")==="coa-trend"&&q.get("company_ids[0]")==="3"&&q.get("end_month")==="2026-11"&&q.get("currency")==="IDR"&&q.get("coa[0]")})'))
        check(prefix+'hpp_classified_as_cogs', c.js('[...document.querySelectorAll("[data-closing-pnl-activity] tbody tr")].filter(r=>r.textContent.includes("500.111.101.04")).every(r=>r.cells[1].textContent.includes("Harga Pokok Penjualan"))'))
        check(prefix+'payroll_tax_operating_expense', c.js('[...document.querySelectorAll("[data-closing-pnl-activity] tbody tr")].filter(r=>r.textContent.includes("Beban PPh 21 Karyawan Tetap")).every(r=>r.cells[1].textContent.includes("Beban Operasional"))'))
        check(prefix+'blocker_list_collapsed', c.js('[...document.querySelectorAll(".closing-warning details")].every(d=>!d.open)'))
        (OUT/f'pmi-name-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
        c.js('document.querySelector("[data-closing-pnl-activity]").scrollIntoView()')
        (OUT/f'pmi-name-accounts-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    check('no_browser_exceptions',not ERRORS)
finally:
    (OUT/'browser.json').write_text(json.dumps({'checks':checks,'count':len(checks),'passed':sum(x['pass'] for x in checks),'authenticated_http_browser':False,'transport':'static replay of actual authorized controller Blade'},indent=2))
    browser.terminate(); browser.wait(timeout=10); server.shutdown()
print(json.dumps({'checks':len(checks),'passed':sum(x['pass'] for x in checks)}))
