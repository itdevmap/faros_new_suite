"""Actual metadata-only Blade plus mocked terminal polling. No authenticated session/finance writes."""
import ast, base64, json, os, re, shutil, subprocess, tempfile, time, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-17/readiness'
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
profile = Path(tempfile.mkdtemp(prefix='faros-closing-readiness-'))
checks, ERRORS, REQUESTS = [], [], []
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))


def check(name, value):
    checks.append({'name': name, 'passed': bool(value)})
    if not value:
        raise RuntimeError(name)


def wait(expression):
    for _ in range(200):
        if c.js(expression):
            return
        time.sleep(.025)
    raise RuntimeError('Browser timeout: ' + expression[:80])


def capture(name):
    (OUT / (name + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']))


def load(width, status=None):
    c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 1000, 'deviceScaleFactor': 1, 'mobile': False})
    html = (ROOT / 'faros-app/storage/app/private/closing-readiness/cash-flow-october-actual.html').read_text(encoding='utf8')
    html = re.sub(r'<script\b(?![^>]*data-closing-state)[^>]*>.*?</script>', '', html, flags=re.S | re.I)
    if status:
        pending = '<section class="closing-warning" data-closing-preparing><strong>Menyiapkan laporan Closing</strong><p data-closing-preparing-message>Fixture polling terminal</p><span class="closing-skeleton"></span><a href="#">Periksa kembali</a></section>'
        html = html.replace('<div class="closing-kpis ', pending + '<div class="closing-kpis ', 1)
    c.call('Page.setDocumentContent', {'frameId': c.call('Page.getFrameTree')['frameTree']['frame']['id'], 'html': html})
    wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    c.js('window.qaRequests=[];window.qaNativeTimeout??=window.setTimeout.bind(window);window.setTimeout=(fn,ms,...args)=>qaNativeTimeout(fn,ms===5000?1:ms,...args);window.fetch=async(url,options={})=>{qaRequests.push({url:String(url),method:options.method||"GET"});return new Response(JSON.stringify({status:' + json.dumps(status or 'READY') + '}),{status:200,headers:{"Content-Type":"application/json"}})};true')
    c.js('(async()=>{const m=await import("/js/closing.js?readiness-20261217");m.mountClosing(document);return true})()')
    wait('document.querySelector("[data-closing]").dataset.mounted==="1"')
    note = 'SYNTHETIC TERMINAL POLL / ACTUAL METADATA BLADE' if status else 'ACTUAL RETAINED SOURCE METADATA / CLI BLADE / BUKAN SAP REPORT UAT'
    c.js('const note=document.createElement("div");note.textContent=' + json.dumps(note) + ';note.style.cssText="position:fixed;bottom:0;right:0;z-index:99;background:#fff8df;padding:3px 6px;font-size:8px;color:#775b25";document.body.append(note);window.scrollTo(0,0);true')


try:
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    raw_js = c.js
    c.js = lambda expression: raw_js('(()=>eval(' + json.dumps(expression) + '))()')
    c.call('Page.enable')
    c.call('Runtime.enable')
    c.call('Page.navigate', {'url': 'http://127.0.0.1:8871/login'})
    time.sleep(.3)
    for width in [1440, 390]:
        load(width)
        check(f'{width}_no_preparing_or_skeleton', c.js('!document.querySelector("[data-closing-preparing]")&&!document.querySelector(".closing-warning .closing-skeleton")'))
        check(f'{width}_issues_expanded', c.js('[...document.querySelectorAll("details[open] summary")].some(e=>e.textContent.includes("Kebutuhan data per SBU"))'))
        check(f'{width}_cash_mapping_reason', c.js('document.querySelector(".closing").textContent.includes("pemetaan akun kas dan alokasi transaksi Cash Flow belum lengkap")'))
        check(f'{width}_source_and_currency_reasons', c.js('const t=document.querySelector(".closing").textContent;t.includes("Belum ada sumber SAP aktif")&&t.includes("Mata uang lokal company belum terverifikasi")'))
        check(f'{width}_unknown_not_zero', c.js('const cards=[...document.querySelectorAll(".closing-kpi strong")];cards.length===3&&cards.every(x=>x.textContent==="N/A")'))
        check(f'{width}_details_disabled', c.js('[...document.querySelectorAll("[data-closing-target]")].every(x=>x.disabled)'))
        check(f'{width}_no_fetch', c.js('qaRequests.length===0'))
        check(f'{width}_no_page_overflow', c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        capture(f'cash-flow-actual-incomplete-{width}')
    for status in ['FAILED', 'WORKER_REQUIRED', 'PREPARING']:
        load(1440, status)
        expected = 'WAIT_EXCEEDED' if status == 'PREPARING' else status
        wait('document.querySelector("[data-closing-preparation-stopped]")?.dataset.closingPreparationStopped===' + json.dumps(expected))
        check(status + '_stops_loading_label', c.js('document.querySelector("[data-closing-preparing] strong").textContent==="Laporan belum dapat ditampilkan"'))
        check(status + '_hides_skeleton', c.js('[...document.querySelectorAll("[data-closing-preparing] .closing-skeleton")].every(x=>x.hidden)'))
        check(status + '_bounded_get_only', c.js('qaRequests.length<=120&&qaRequests.every(x=>x.method==="GET"&&x.url.includes("/closing/status?"))'))
    capture('terminal-poll-wait-exceeded-1440')
    check('no_runtime_exceptions', len(ERRORS) == 0)
    (OUT / 'browser.json').write_text(json.dumps({'provenance': 'Actual authorized local CLI metadata Blade; no browser login/SAP/report reconciliation. Terminal status requests mocked and timers accelerated.', 'checks': checks}, indent=2), encoding='utf8')
    print(json.dumps({'checks': len(checks), 'passed': sum(x['passed'] for x in checks)}))
finally:
    (OUT / 'browser-attempt.json').write_text(json.dumps({'checks': checks}, indent=2), encoding='utf8')
    browser.terminate()
    try:
        browser.wait(timeout=8)
    except subprocess.TimeoutExpired:
        browser.kill()
        browser.wait(timeout=8)
    resolved = profile.resolve()
    if resolved.parent == Path(tempfile.gettempdir()).resolve() and resolved.name.startswith('faros-closing-readiness-'):
        shutil.rmtree(resolved, ignore_errors=True)
