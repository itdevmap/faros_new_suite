"""Native Chromium geometry/control checks on masked actual Blade; no finance requests."""
import ast, base64, json, os, re, shutil, subprocess, tempfile, time, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/ar-ap-panel-layout/2026-12-14'
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
checks, geometry = [], []
REQUESTS, ERRORS = [], []
profile = Path(tempfile.mkdtemp(prefix='faros-panels-'))
browser = subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'), '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))

def check(name, passed):
    checks.append({'name': name, 'passed': bool(passed)})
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
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        c.call(method)
    c.call('Page.navigate', {'url': 'http://127.0.0.1:8871/login'})
    time.sleep(.5)
    for module in ['ar', 'ap']:
        for journey in ['dashboard', 'aging']:
            html = re.sub(r'<script\b[^>]*>.*?</script>', '', (OUT / f'{module}-{journey}.html').read_text(encoding='utf8'), flags=re.S | re.I)
            for width in [1672, 1366, 1024, 768, 390]:
                prefix = f'{module}_{journey}_{width}'
                c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 1200, 'deviceScaleFactor': 1, 'mobile': False})
                c.call('Page.setDocumentContent', {'frameId': c.call('Page.getFrameTree')['frameTree']['frame']['id'], 'html': html})
                for _ in range(150):
                    if c.js('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'):
                        break
                    time.sleep(.05)
                time.sleep(.15)
                check(prefix + '_styles_loaded', c.js('document.querySelectorAll("link[rel=stylesheet]").length>2 && [...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)'))
                g = c.js('''(()=>{const r=s=>{let a=document.querySelector(s).getBoundingClientRect();return {x:a.x,y:a.y,width:a.width,height:a.height,bottom:a.bottom,right:a.right}};return {progress:r('.ar-progress'),aging:r('.ar-summary-row>.ar-card:last-child'),filters:r('.ar-filters'),list:r('.ar-invoice-list'),detail:r('.ar-detail'),analytics:r('.ar-portfolio-summary'),bottom:r('.ar-bottom-grid'),workspace:r('.ar-v2-workspace'),overflow:document.documentElement.scrollWidth>innerWidth+1}})()''')
                geometry.append({'module': module, 'journey': journey, 'viewport': width, 'rectangles': g})
                check(prefix + '_03_below_02', g['aging']['y'] >= g['progress']['bottom'] + 8)
                check(prefix + '_04_below_03', g['filters']['y'] >= g['aging']['bottom'])
                check(prefix + '_04_full_width', abs(g['filters']['width'] - g['workspace']['width']) < 2)
                check(prefix + '_05_below_04', g['list']['y'] >= g['filters']['bottom'] + 8)
                if g['workspace']['width'] >= 950:
                    check(prefix + '_05_06_aligned', abs(g['list']['y'] - g['detail']['y']) < 1)
                    check(prefix + '_05_wider_than_06', g['list']['width'] > g['detail']['width'] * 1.7)
                    check(prefix + '_05_06_separate', g['list']['right'] + 8 <= g['detail']['x'])
                else:
                    check(prefix + '_05_06_stack', g['detail']['y'] >= g['list']['bottom'] + 8)
                check(prefix + '_07_after_work_area', g['analytics']['y'] >= max(g['list']['bottom'], g['detail']['bottom']))
                check(prefix + '_08_after_07', g['bottom']['y'] >= g['analytics']['bottom'])
                check(prefix + '_no_page_horizontal_overflow', not g['overflow'])
                check(prefix + '_page_size_bound_to_filters', c.js('document.querySelector(".ar-pagesize select").form===document.querySelector("#ar-list-filters")'))
                check(prefix + '_search_post_with_csrf', c.js('document.querySelector(".ar-filters form").method==="post" && !!document.querySelector(".ar-filters form input[name=_token]")'))
                check(prefix + '_cancel_filter_available', c.js('!!document.querySelector("#ar-list-filters [name=matching_status] option[value=EXCLUDED]")'))
                check(prefix + '_detail_navigation_available', c.js('!!document.querySelector(".ar-invoice-list td a[href*=selected]")'))
                c.js('document.querySelector(".ar-advanced-filters").open=true;document.querySelector("#ar-list-filters [name=sap_status]").value="CLOSED";true')
                check(prefix + '_advanced_filters_and_value_work', c.js('document.querySelector("[name=sap_status]").getBoundingClientRect().height>0 && new FormData(document.querySelector("#ar-list-filters")).get("sap_status")==="CLOSED"'))
                check(prefix + '_expanded_filters_no_overflow', c.js('document.documentElement.scrollWidth<=innerWidth+1'))
                c.js('document.querySelector(".ar-advanced-filters").open=false;true')
                if journey == 'dashboard' and width in [1672, 390]:
                    c.js('document.querySelector(".ar-summary-row").scrollIntoView({block:"start"});true')
                    time.sleep(.1)
                    (OUT / f'{module}-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
    check('no_browser_script_errors', not ERRORS)
finally:
    (OUT / 'browser-checks.json').write_text(json.dumps({'provenance': 'Native Chromium; current masked retained-source Blade and live local CSS; scripts stripped to prevent finance/session actions; no logged-in business UAT.', 'checks': checks, 'geometry': geometry, 'errors': ERRORS}, indent=2), encoding='utf8')
    browser.terminate()
    browser.wait(timeout=10)
    assert profile.resolve().parent == Path(tempfile.gettempdir()).resolve() and profile.name.startswith('faros-panels-')
    shutil.rmtree(profile, ignore_errors=True)
print(json.dumps({'checks': len(checks), 'passed': all(x['passed'] for x in checks)}))
