"""Native Chrome replay of authorized retained-source Blade, not authenticated HTTP UAT."""
import ast, base64, json, os, subprocess, tempfile, time, urllib.request
from pathlib import Path

root = Path(__file__).resolve().parents[1]
out = root / 'docs/evidence/closing/2026-12-23/pnl-journal-reference-01'
if (out / 'browser.json').exists():
    raise RuntimeError('Preserve evidence')
tree = ast.parse((root / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
profile = Path(tempfile.mkdtemp(prefix='faros-journal-refs-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
checks = []
def check(name, passed):
    checks.append({'name': name, 'pass': bool(passed)})
    if not passed:
        raise RuntimeError(name)
try:
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    c.call('Page.enable'); c.call('Runtime.enable')
    count = json.loads((out / 'actual.json').read_text())['journal_count']
    for width in (1440, 390):
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 900, 'deviceScaleFactor': 1, 'mobile': width < 600})
        c.call('Page.navigate', {'url': (out / 'actual.html').as_uri()})
        for _ in range(100):
            if c.js('!!document.querySelector("[data-closing-pnl-journal-references]")'):
                break
            time.sleep(.05)
        check(f'{width}_all_actual_journals', c.js('document.querySelectorAll("tbody tr").length') == count)
        check(f'{width}_exact_pmi_references', c.js('document.body.textContent.includes("364141") && document.body.textContent.includes("368126")'))
        check(f'{width}_source_and_period_labels', c.js('document.body.textContent.includes("CompanyDB") && document.body.textContent.includes("Bulan pembanding") && document.body.textContent.includes("Periode laporan")'))
        check(f'{width}_no_page_overflow', c.js('document.documentElement.scrollWidth<=innerWidth+1'))
        (out / f'journal-references-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']))
finally:
    (out / 'browser.json').write_text(json.dumps({'checks': checks, 'passed': sum(x['pass'] for x in checks), 'authenticated_http': False, 'transport': 'Native Chrome replay of actual authorized Blade partial'}, indent=2))
    browser.terminate(); browser.wait(timeout=10)
print(json.dumps({'checks': len(checks), 'passed': sum(x['pass'] for x in checks)}))
