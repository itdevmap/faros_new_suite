"""Measure actual browser data visibility with a normally authenticated audit session.

Business POSTs are blocked before application scripts run. Evidence contains
timings/counts only, never cookies, document contents, credentials or amounts.
"""
import argparse
import ast
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
REQUESTS, ERRORS = [], []
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[node for node in tree.body if isinstance(node, (ast.Import, ast.ImportFrom)) or isinstance(node, ast.ClassDef) and node.name == 'CDP'], type_ignores=[]), '<existing-cdp>', 'exec'), globals())
parser = argparse.ArgumentParser()
parser.add_argument('--base', required=True)
parser.add_argument('--cookies-private', required=True)
parser.add_argument('--output', required=True)
parser.add_argument('--passes', type=int, default=2)
args = parser.parse_args()
pages = [('dashboard', '/dashboard')]
for module, tabs in {
    'statements': ['Email Inbox', 'Review & Approval', 'Riwayat'],
    'bank': ['Matching', 'Bank-to-GL', 'Selisih & Issue', 'Laporan'],
    'ar': ['Dashboard AR', 'Daftar Invoice', 'Incoming Payments'],
    'ap': ['Dashboard AP', 'Daftar Invoice', 'Outgoing Payments'],
}.items():
    pages.extend((module + '.' + tab, '/workspace/' + module + '?' + urllib.parse.urlencode({'tab': tab})) for tab in tabs)
profile = Path(tempfile.mkdtemp(prefix='faros-load-audit-chrome-'))
browser = subprocess.Popen([r'C:/Program Files/Google/Chrome/Application/chrome.exe', '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
out = {'scope': 'Actual local browser and compiled assets, normal-login audit cookies, independent session/company. Business POSTs blocked. Primary data visibility and incomplete secondary panels recorded separately.', 'budget_ms': 1000, 'samples': []}
destination = Path(args.output)
destination.parent.mkdir(parents=True, exist_ok=True)
try:
    for _ in range(200):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('Owned audit browser did not start')
    client = CDP(next(page['webSocketDebuggerUrl'] for page in json.load(urllib.request.urlopen('http://127.0.0.1:' + port + '/json')) if page['type'] == 'page'))
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        client.call(method)
    client.call('Network.setCookies', {'cookies': json.loads(Path(args.cookies_private).read_text(encoding='utf8'))})
    client.call('Page.addScriptToEvaluateOnNewDocument', {'source': """
        window.__farosAuditBlocked=0;
        const nativeFetch=window.fetch;
        window.fetch=function(input,options={}){
            const method=(options.method || input?.method || 'GET').toUpperCase();
            if(!['GET','HEAD'].includes(method)){
                window.__farosAuditBlocked++;
                return Promise.resolve(new Response(JSON.stringify({message:'Audit sesi baca: tindakan bisnis tidak dijalankan.'}),{status:403,headers:{'Content-Type':'application/json'}}));
            }
            return nativeFetch.call(this,input,options);
        };
        document.addEventListener('submit',event=>{if((event.target.method||'get').toLowerCase()!=='get'){event.preventDefault();window.__farosAuditBlocked++;}},true);
    """})
    client.call('Emulation.setDeviceMetricsOverride', {'width': 1366, 'height': 768, 'deviceScaleFactor': 1, 'mobile': False})
    expression = """(()=>{
        const root=document.querySelector('#premium-shell'),main=document.querySelector('main');
        const pending=main?[...main.querySelectorAll('[data-dashboard-display-pending],[data-bank-difference-pending="1"],[data-bank-gl-pending],[data-bank-issue-pending],[data-bank-summary-pending],[data-ar-analysis-pending],[data-document-display="PREPARING"],[data-display-status="PREPARING"],[data-display-status="REFRESHING"],[data-display-status="WAITING_MEMORY"]')]:[];
        const error=!!main&&main.textContent.includes('Permintaan belum dapat diselesaikan');
        const mounted=root?.dataset.ready==='true'&&!root.matches('[aria-busy="true"]');
        const module=location.pathname.split('/')[2],tab=new URL(location.href).searchParams.get('tab');
        let primary=false;
        if(mounted&&main&&!error){
            if(module==='bank'&&tab==='Matching')primary=!!main.querySelector('[data-bank-transactions] tbody tr,.v2-transaction-list a');
            else if(module==='bank'&&tab==='Bank-to-GL')primary=!!main.querySelector('[data-gl-row-pairs] tbody tr');
            else if(module==='bank'&&tab==='Selisih & Issue')primary=!!main.querySelector('[data-bank-issue-result]');
            else if(module==='ar'||module==='ap')primary=!main.querySelector('[data-document-display="PREPARING"]')&&!!main.querySelector('table,.ar-kpis,.ar-workspace-kpis');
            else if(location.pathname==='/dashboard')primary=!!main.querySelector('.v3-kpi strong')&&(!pending.length||[...main.querySelectorAll('.v3-kpi strong')].some(e=>/\d/.test(e.textContent)));
            else primary=!!main.querySelector('table,.v3-card');
            if(!pending.length)primary=true;
        }
        const nav=performance.getEntriesByType('navigation')[0];
        return {mounted,primary,error,pending:pending.length,blocked_posts:window.__farosAuditBlocked||0,
            browser_ms:Math.round(performance.now()),ttfb_ms:nav?Math.round(nav.responseStart-nav.startTime):null,
            server_ms:nav?.serverTiming.find(e=>e.name==='faros')?.duration??null,
            shell_bytes:root?root.outerHTML.length:0,path:location.pathname,query:location.search,time_origin:performance.timeOrigin};
    })()"""
    for iteration in range(args.passes):
        for page, path in pages:
            previous_origin = client.js('performance.timeOrigin')
            client.call('Page.navigate', {'url': args.base.rstrip('/') + path})
            first = None
            started = time.monotonic()
            while time.monotonic() - started < 20:
                try:
                    sample = client.js(expression)
                except RuntimeError:
                    time.sleep(.025)
                    continue
                expected = urllib.parse.urlparse(path)
                if (sample['time_origin'] == previous_origin or sample['path'] != expected.path
                        or urllib.parse.parse_qs(sample['query'].lstrip('?')) != urllib.parse.parse_qs(expected.query)):
                    time.sleep(.025)
                    continue
                if sample['error'] or sample['primary']:
                    first = sample
                    break
                time.sleep(.025)
            sample = first or client.js(expression)
            sample.update(page=page, iteration=iteration + 1, data_visible_ms=sample['browser_ms'] if sample['primary'] else None, fully_ready=sample['primary'] and sample['pending'] == 0)
            sample.pop('path', None)
            sample.pop('query', None)
            sample.pop('time_origin', None)
            out['samples'].append(sample)
            destination.write_text(json.dumps(out, indent=2), encoding='utf8')
            print(json.dumps(sample), flush=True)
finally:
    destination.write_text(json.dumps(out, indent=2), encoding='utf8')
    subprocess.run(['taskkill', '/PID', str(browser.pid), '/T', '/F'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    # Only the exact, freshly created task profile contains these audit cookies.
    if profile.resolve().parent == Path(tempfile.gettempdir()).resolve() and profile.name.startswith('faros-load-audit-chrome-'):
        shutil.rmtree(profile, ignore_errors=True)
