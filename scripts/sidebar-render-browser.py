"""Sidebar QA using isolated Blade exports and real assets; no business requests or writes.

Export fixtures with SidebarRenderStabilityTest and FAROS_SIDEBAR_VISUAL_DIR first.
An optional FAROS_SIDEBAR_BEFORE directory contains the pre-fix asset snapshot.
"""
import ast
import base64
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import threading
import time
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
FIXTURES = Path(os.environ.get('FAROS_SIDEBAR_VISUAL_DIR', str(Path(tempfile.gettempdir()) / 'faros-sidebar-visual')))
BEFORE = Path(os.environ['FAROS_SIDEBAR_BEFORE']) if os.environ.get('FAROS_SIDEBAR_BEFORE') else None
OUT = ROOT / 'docs/evidence/sidebar-render-stability'
OUT.mkdir(parents=True, exist_ok=True)
REQUESTS, ERRORS = [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[node for node in tree.body if isinstance(node, (ast.Import, ast.ImportFrom)) or isinstance(node, ast.ClassDef) and node.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())


class Handler(SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(ROOT / 'faros-app/public'), **kwargs)

    def log_message(self, *args):
        pass

    def handle(self):
        try:
            super().handle()
        except (ConnectionResetError, BrokenPipeError):
            pass

    def send_content(self, data, mime):
        self.send_response(200)
        self.send_header('Content-Type', mime)
        self.send_header('Cache-Control', 'no-store')
        self.end_headers()
        self.wfile.write(data.encode('utf8'))

    def do_POST(self):
        self.send_error(405)

    def do_GET(self):
        path = self.path.split('?')[0]
        if path.startswith(('/view/', '/old/')):
            module = path.rsplit('/', 1)[-1]
            if module not in ['dashboard', 'statements', 'bank', 'ar', 'ap']:
                self.send_error(404)
                return
            html = (FIXTURES / (module + '.html')).read_text(encoding='utf8')
            html = re.sub(r'<script\b(?![^>]*data-sidebar-state)[^>]*>.*?</script>', '', html, flags=re.S)
            html = re.sub(r'https?://(?:127\.0\.0\.1|localhost)(?::\d+)?', '', html)
            html = re.sub(r'(<meta name="csrf-token" content=")[^"]*', r'\1REDACTED', html)
            html = re.sub(r'data-control-module="[^"]*"', 'data-control-module="/js/qa-sidebar.js"', html)
            if path.startswith('/old/'):
                html = re.sub(r'<link[^>]*workspace-geometry\.css[^>]*>', '', html)
                html = re.sub(r'<script\b[^>]*data-sidebar-state[^>]*>.*?</script>', '', html, flags=re.S)
                for name in ['dashboard-v3.css', 'workspace-shell.css']:
                    html = html.replace('/css/' + name, '/baseline/' + name)
            html = html.replace('</head>', '<script src="/js/premium.js?sidebar-qa" defer></script></head>')
            self.send_content(html, 'text/html; charset=utf-8')
        elif path == '/js/qa-sidebar.js':
            self.send_content("export async function mount(root){await new Promise(r=>setTimeout(r,500));const url=location.pathname.startsWith('/old/')?'/js/baseline-v3-shell.js':'/js/v3-shell.js?sidebar-qa';(await import(url)).mountShell(root);root.dataset.sidebarReady='true'}", 'text/javascript')
        elif path == '/js/baseline-v3-shell.js' and BEFORE:
            self.send_content((BEFORE / 'public/js/v3-shell.js').read_text(encoding='utf8'), 'text/javascript')
        elif path.startswith('/baseline/') and BEFORE:
            self.send_content((BEFORE / 'public/css' / path.rsplit('/', 1)[-1]).read_text(encoding='utf8'), 'text/css')
        else:
            if path == '/css/workspace-shell.css':
                time.sleep(.25)
            super().do_GET()


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-sidebar-browser-'))
browser = subprocess.Popen([r'C:/Program Files/Google/Chrome/Application/chrome.exe', '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
result = {'provenance': 'Native Chrome, actual Blade exported from isolated Testing fixtures. Real premium.js and v3-shell.js; module mounting delayed 500ms and late shell CSS delayed 250ms. No operational data or business writes.', 'cases': []}


def wait(expression):
    for _ in range(150):
        if c.js(expression):
            return
        time.sleep(.1)
    raise RuntimeError('Readiness failed: ' + expression)


def geometry():
    return c.js("({trace:window.sidebarTrace,width:document.querySelector('#v3-sidebar').getBoundingClientRect().width,left:document.querySelector('.v3-workspace').getBoundingClientRect().left,collapsed:document.querySelector('#premium-shell').classList.contains('v3-collapsed')})")


def navigate(url):
    previous = c.js('performance.timeOrigin')
    c.call('Page.navigate', {'url': url})
    wait("performance.timeOrigin!==" + str(previous) + " && document.querySelector('[data-sidebar-ready]')?.dataset.sidebarReady==='true'")


try:
    for _ in range(300):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('QA Chrome failed to start')
    c = CDP(next(page['webSocketDebuggerUrl'] for page in json.load(urllib.request.urlopen('http://127.0.0.1:' + port + '/json')) if page['type'] == 'page'))
    c.call('Page.enable')
    c.call('Runtime.enable')
    c.call('Page.addScriptToEvaluateOnNewDocument', {'source': """
        const params=new URL(location.href).searchParams;
        const key='faros.workspace.sidebarCollapsed';
        try{sessionStorage.setItem(key,params.get('collapsed')==='true'?'true':'false')}catch{}
        if(params.has('blocked')){
            Storage.prototype.getItem=()=>{throw new DOMException('Storage blocked','SecurityError')};
            Storage.prototype.setItem=()=>{throw new DOMException('Storage blocked','SecurityError')};
        }
        window.sidebarTrace=[];window.recordSidebar=true;
        function measure(){
            const sidebar=document.querySelector('#v3-sidebar'), workspace=document.querySelector('.v3-workspace');
            if(window.recordSidebar&&sidebar&&workspace){
                const frame={width:sidebar.getBoundingClientRect().width,left:workspace.getBoundingClientRect().left};
                const previous=window.sidebarTrace.at(-1);
                if(!previous||Math.abs(frame.width-previous.width)>.1||Math.abs(frame.left-previous.left)>.1)window.sidebarTrace.push(frame);
            }
            requestAnimationFrame(measure);
        }requestAnimationFrame(measure);
    """})
    origin = 'http://127.0.0.1:' + str(server.server_port)
    if BEFORE:
        c.call('Emulation.setDeviceMetricsOverride', {'width': 1366, 'height': 900, 'deviceScaleFactor': 1, 'mobile': False})
        navigate(origin + '/old/ar?collapsed=true')
        time.sleep(.25)
        result['before'] = geometry()
        assert any(frame['width'] > 100 for frame in result['before']['trace']) and abs(result['before']['width'] - 64) < 1, result['before']
    cases = [(module, 1366, collapsed, False) for module in ['dashboard', 'statements', 'bank', 'ar', 'ap'] for collapsed in [False, True]]
    cases += [('ar', width, collapsed, False) for width in [1440, 1024, 900, 390] for collapsed in [False, True]]
    cases += [('ar', 1366, False, True)]
    for module, width, collapsed, blocked in cases:
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 900, 'deviceScaleFactor': 1, 'mobile': False})
        navigate(origin + '/view/' + module + '?collapsed=' + str(collapsed).lower() + ('&blocked=1' if blocked else ''))
        time.sleep(.25)
        check = geometry()
        expected = 64 if collapsed and width > 760 else (192 if width >= 1024 else 220)
        left = 0 if width <= 760 else expected
        assert check['trace'] and all(abs(frame['width'] - expected) < 1 and abs(frame['left'] - left) < 1 for frame in check['trace']), (module, width, collapsed, check)
        check.update(module=module, viewport=width, savedCollapsed=collapsed, blockedStorage=blocked)
        result['cases'].append(check)
        c.js('window.recordSidebar=false;true')
        if module == 'ar' and width in [1366, 390]:
            (OUT / (module + '-' + str(width) + '-' + str(collapsed).lower() + ('-blocked' if blocked else '') + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
            c.js("document.querySelector('[data-v3-sidebar-toggle]').click();true")
            time.sleep(.25)
            if width <= 760:
                assert c.js("document.querySelector('#premium-shell').classList.contains('v3-mobile-open') && !document.querySelector('#v3-sidebar').inert")
                c.call('Input.dispatchKeyEvent', {'type': 'keyDown', 'key': 'Escape', 'code': 'Escape', 'windowsVirtualKeyCode': 27})
                c.call('Input.dispatchKeyEvent', {'type': 'keyUp', 'key': 'Escape', 'code': 'Escape', 'windowsVirtualKeyCode': 27})
                wait("!document.querySelector('#premium-shell').classList.contains('v3-mobile-open')")
            else:
                assert abs(geometry()['width'] - (192 if collapsed else 64)) < 1
                c.js("document.querySelector('[data-v3-sidebar-toggle]').click();true")
                time.sleep(.25)
                if collapsed and not blocked:
                    c.js("window.sidebarTrace=[];window.recordSidebar=true;window.oldRoot=document.querySelector('#premium-shell');const link=document.createElement('a');link.href='/view/ap?collapsed=true';link.dataset.premiumNav='';link.textContent='QA AP';document.querySelector('#main-content').append(link);link.click();true")
                    wait("document.querySelector('#premium-shell')!==window.oldRoot && document.querySelector('[data-sidebar-ready]')?.dataset.sidebarReady==='true'")
                    time.sleep(.25)
                    nav = geometry()
                    assert nav['trace'] and all(abs(frame['width'] - 64) < 1 and abs(frame['left'] - 64) < 1 for frame in nav['trace']), nav
                    result['navigation'] = nav
                    c.js("window.sidebarTrace=[];window.oldRoot=document.querySelector('#premium-shell');document.querySelector('[data-refresh-preview]').click();true")
                    wait("document.querySelector('#premium-shell')!==window.oldRoot && document.querySelector('[data-sidebar-ready]')?.dataset.sidebarReady==='true'")
                    time.sleep(.25)
                    refreshed = geometry()
                    assert refreshed['trace'] and all(abs(frame['width'] - 64) < 1 and abs(frame['left'] - 64) < 1 for frame in refreshed['trace']), refreshed
                    result['workspaceRefresh'] = refreshed
                if not blocked:
                    previous = c.js('performance.timeOrigin')
                    c.call('Page.reload', {'ignoreCache': False})
                    wait("performance.timeOrigin!==" + str(previous) + " && document.querySelector('[data-sidebar-ready]')?.dataset.sidebarReady==='true'")
                    time.sleep(.25)
                    reloaded = geometry()
                    assert reloaded['trace'] and all(abs(frame['width'] - expected) < 1 and abs(frame['left'] - left) < 1 for frame in reloaded['trace']), reloaded
                    result.setdefault('browserReloads', []).append(reloaded)
    assert not ERRORS, ERRORS
    result['status'] = 'PASS'
    print(json.dumps({'status': 'PASS', 'stable_load_cases': len(result['cases']), 'browser_reloads': len(result.get('browserReloads', [])), 'workspace_refresh': 'PASS', 'before_jump_reproduced': BEFORE is not None, 'navigation': 'PASS', 'manual_toggle': 'PASS', 'mobile_escape': 'PASS', 'blocked_storage': 'PASS'}))
finally:
    (OUT / 'checks.json').write_text(json.dumps(result, indent=2), encoding='utf8')
    subprocess.run(['taskkill', '/PID', str(browser.pid), '/T', '/F'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    server.shutdown()
