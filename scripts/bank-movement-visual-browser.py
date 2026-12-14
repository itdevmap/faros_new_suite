"""Native Chromium verification of real Blade output. No login, clicks, or finance writes."""
import ast
import base64
import json
import os
import subprocess
import tempfile
import time
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/bank-movement-visual/2026-12-13'
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp-transport>', 'exec'), globals())
checks = []
browser = None
profile = Path(tempfile.mkdtemp(prefix='faros-movement-visual-'))


def check(name, passed, detail=None):
    checks.append({'name': name, 'passed': bool(passed), 'detail': detail})
    if not passed:
        raise AssertionError(name + ': ' + str(detail))


try:
    browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
    for _ in range(100):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    c.call('Page.enable')
    c.call('Runtime.enable')

    def evaluate(source):
        result = c.call('Runtime.evaluate', {'expression': source, 'returnByValue': True})
        if 'exceptionDetails' in result:
            raise RuntimeError(str(result['exceptionDetails']))
        return result['result'].get('value')

    def load(name, width, height=1000):
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': False})
        frame = c.call('Page.getFrameTree')['frameTree']['frame']['id']
        c.call('Page.setDocumentContent', {'frameId': frame, 'html': (OUT / f'{name}.html').read_text(encoding='utf-8')})
        time.sleep(.2)

    def semantics():
        return json.loads(evaluate("""JSON.stringify({
          rows:[...document.querySelectorAll('[data-movement-account]')].map(li=>({
            id:li.dataset.movementAccount,href:li.querySelector('a')?.getAttribute('href'),
            amount:li.querySelector('b').textContent.trim(),
            period:li.querySelector('small').textContent.replace(/\\s+/g,' ').trim()})),
          total:document.querySelector('[data-all-account-movement]').outerHTML,
          note:[...document.querySelectorAll('.bank-movement-detail small')].at(-1).textContent.trim()
        })"""))

    def layout():
        return json.loads(evaluate("""JSON.stringify({
          columns:getComputedStyle(document.querySelector('.bank-movement-accounts')).gridTemplateColumns.split(' ').length,
          pageOverflow:document.documentElement.scrollWidth>innerWidth,
          cardOverflow:[...document.querySelectorAll('.bank-movement-account')].some(e=>e.scrollWidth>e.clientWidth+1),
          amountSize:parseFloat(getComputedStyle(document.querySelector('.bank-movement-amount')).fontSize),
          periodSize:parseFloat(getComputedStyle(document.querySelector('.bank-movement-period')).fontSize)
        })"""))

    def capture(name, detail_only=True):
        args = {'format': 'png', 'captureBeyondViewport': True}
        if detail_only:
            rect = json.loads(evaluate("JSON.stringify((()=>{const r=document.querySelector('.bank-movement-detail').getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height,scale:1}})())"))
            args['clip'] = rect
        (OUT / name).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', args)['data']))

    load('before', 1126)
    before = semantics()
    capture('before-1126.png')
    load('after', 1126)
    after = semantics()
    check('Exact amounts, zero/negative sign, period, note, upper total article and scoped drill-through unchanged', before == after)
    check('Accessible full-panel links include identity, amount and period', evaluate("[...document.querySelectorAll('.bank-movement-account')].every(a=>a.tagName==='A' && a.hasAttribute('data-premium-nav') && a.getAttribute('aria-label')?.includes('Bank-to-GL') && a.querySelector('.bank-movement-identity') && a.querySelector('b') && a.querySelector('small'))"))
    c.call('Input.dispatchKeyEvent', {'type': 'keyDown', 'key': 'Tab', 'code': 'Tab', 'windowsVirtualKeyCode': 9})
    c.call('Input.dispatchKeyEvent', {'type': 'keyUp', 'key': 'Tab', 'code': 'Tab', 'windowsVirtualKeyCode': 9})
    check('Keyboard focus has visible mint outline', evaluate("document.activeElement.matches('a.bank-movement-account:focus-visible') && getComputedStyle(document.activeElement).outlineWidth==='2px'"))
    capture('keyboard-focus.png')

    for width, columns in [(1366, 4), (1126, 4), (768, 2), (683, 2), (390, 1), (320, 1)]:
        load('after', width)
        state = layout()
        check(f'Responsive {width}px / {columns} columns / no overflow / readable type', state['columns'] == columns and not state['pageOverflow'] and not state['cardOverflow'] and state['amountSize'] >= 18 and state['periodSize'] >= 12, state)
        if width == 390:
            check('Four normal account panels fully visible on phone without internal clipping', evaluate("(()=>{const l=document.querySelector('.bank-movement-accounts');return l.scrollHeight<=l.clientHeight+1})()"))
        capture(f'after-{width}.png', detail_only=width > 400)
    load('after', 1366)
    evaluate("document.querySelector('.bank-summary-wrap').style.width='420px'")
    state = layout()
    check('Narrow container on wide screen uses one column', state['columns'] == 1 and not state['cardOverflow'], state)
    capture('narrow-container.png')

    for width in [1126, 390, 320]:
        load('negatives', width)
        state = layout()
        check(f'Long currency amount / bank name fit at {width}px', not state['pageOverflow'] and not state['cardOverflow'], state)
        check(f'Unknown / shared COA / escaped text preserved at {width}px', evaluate("document.querySelector('.bank-movement-unavailable b').textContent==='Belum tersedia' && !document.querySelector('.bank-movement-unavailable').closest('a') && document.querySelector('[data-movement-account=\"4\"] small').textContent.includes('COA dipakai bersama') && document.querySelector('[data-movement-account=\"5\"]').textContent.includes('<script>fixture</script>') && !document.querySelector('script')"))
        capture(f'negatives-{width}.png', detail_only=width > 400)

    # Same shared component is replaced by the existing async summary reader.
    load('after', 1126)
    evaluate("(()=>{const previous=document.querySelector('.bank-summary-wrap');const next=previous.cloneNode(true);previous.replaceWith(next)})()")
    check('Summary replacement retains panel layout and four exact drill-through links', semantics() == after and layout()['columns'] == 4)
finally:
    (OUT / 'browser-checks.json').write_text(json.dumps({'provenance': 'Real Blade and application CSS in native headless Chromium; retained masked read data plus separate synthetic negatives. No authenticated navigation, business UAT or live SAP assertion.', 'passed': bool(checks) and all(x['passed'] for x in checks), 'checks': checks}, indent=2), encoding='utf-8')
    if browser:
        try:
            c.call('Browser.close')
            browser.wait(timeout=10)
        except Exception:
            browser.terminate()
            browser.wait(timeout=10)
print(json.dumps({'passed': True, 'checks': len(checks)}))
