"""Normal logout and removal of this audit's separately approved temporary Chrome profile."""
import ast, json, tempfile, urllib.request, time, subprocess, shutil
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
REQUESTS, ERRORS = [], []
tree = ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
nodes = [n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP']
exec(compile(ast.Module(body=nodes, type_ignores=[]), '<audit-cdp>', 'exec'), globals())
meta_path = Path(tempfile.gettempdir())/'faros-final-premium-real-active.json'
meta = json.loads(meta_path.read_text())
profile = Path(meta['profile']).resolve()
temp_root = Path(tempfile.gettempdir()).resolve()
if profile.parent != temp_root or not profile.name.startswith('faros-final-premium-real-'):
    raise RuntimeError('Refusing cleanup outside exact audit temporary profile boundary')
port = (profile/'DevToolsActivePort').read_text().splitlines()[0]
pages = json.load(urllib.request.urlopen('http://127.0.0.1:'+port+'/json'))
page = next(p for p in pages if p['type'] == 'page' and '127.0.0.1:8871' in p.get('url', ''))
cdp = CDP(page['webSocketDebuggerUrl'])
cdp.socket.settimeout(30)
cdp.call('Runtime.enable')
cdp.call('Page.enable')
logged_out = cdp.js('location.pathname==="/login"')
if not logged_out:
    cdp.js('document.querySelector("form[action*=logout]").requestSubmit();true')
    for _ in range(200):
        if cdp.js('location.pathname==="/login" && document.readyState==="complete"'):
            logged_out = True
            break
        time.sleep(.05)
if not logged_out:
    raise RuntimeError('Normal audit logout did not complete; profile retained')
try:
    cdp.call('Browser.close')
except (RuntimeError, OSError):
    pass
pid = int(meta['pid'])
exited = False
for _ in range(20):
    r = subprocess.run(['powershell', '-NoProfile', '-Command', f'if (Get-Process -Id {pid} -ErrorAction SilentlyContinue) {{ exit 1 }}'], capture_output=True, creationflags=subprocess.CREATE_NO_WINDOW)
    if r.returncode == 0:
        exited = True
        break
    time.sleep(.25)
removed = False
if exited:
    # Checked absolute target remains one exact named direct child of the OS temp directory.
    shutil.rmtree(profile)
    removed = not profile.exists()
    if removed:
        meta_path.unlink()
result = {'normal_logout': logged_out, 'own_browser_exited': exited, 'temporary_profile_deleted': removed,
          'resolved_path_boundary_verified': True, 'main_user_browser_touched': False}
(ROOT/'docs/evidence/final-premium/2026-11-18/audit-browser-cleanup.json').write_text(json.dumps(result, indent=2))
print(json.dumps(result))
