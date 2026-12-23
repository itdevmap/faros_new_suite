"""Serial read audit using normal login; credentials remain in a private local file.

Only login and the audit session's global source selection use POST. Financial
actions, analysis, synchronization, cache flushing and retries are never invoked.
HTML response time is measured separately from browser data visibility.
"""
import argparse
import http.cookiejar
import json
from pathlib import Path
import re
import time
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser()
parser.add_argument('--private', required=True)
parser.add_argument('--output', required=True)
parser.add_argument('--passes', type=int, default=2)
parser.add_argument('--all-tabs', action='store_true')
parser.add_argument('--base')
parser.add_argument('--cookies-private')
args = parser.parse_args()
private = json.loads(Path(args.private).read_text(encoding='utf-8-sig'))
base = (args.base or private['base']).rstrip('/')
cookies = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(cookies))


def get(path, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        return opener.open(urllib.request.Request(base + path, data=body, headers={'User-Agent': 'FAROS-Authorized-Read-Audit'}), timeout=60)
    except urllib.error.HTTPError as error:
        return error


def token(html):
    match = re.search(r'name="_token"\s+value="([^"]+)"', html) or re.search(r'name="csrf-token"\s+content="([^"]+)"', html)
    if not match:
        raise RuntimeError('Expected login/session CSRF field missing')
    return match[1]


with get('/login') as response:
    csrf = token(response.read().decode())
with get('/login', {'_token': csrf, 'email': private['email'], 'password': private['password']}) as response:
    html = response.read().decode()
    if urllib.parse.urlparse(response.url).path == '/login':
        raise RuntimeError('Normal login did not complete')
with get('/context/source', {'_token': token(html), 'source_choice': 'faros:Production', 'context_company_id': private['company_id'], 'return_page': 'dashboard'}) as response:
    response.read()
if args.cookies_private:
    Path(args.cookies_private).write_text(json.dumps([{'name': cookie.name, 'value': cookie.value, 'domain': cookie.domain, 'path': cookie.path, 'secure': cookie.secure, 'httpOnly': cookie.name != 'XSRF-TOKEN'} for cookie in cookies]), encoding='utf8')

tabs = {
    'statements': ['Email Inbox', 'Review & Approval', 'Riwayat'],
    'bank': ['Matching', 'Bank-to-GL', 'Selisih & Issue', 'Laporan'],
    'ar': ['Dashboard AR', 'Daftar Invoice', 'Incoming Payments'],
    'ap': ['Dashboard AP', 'Daftar Invoice', 'Outgoing Payments'],
}
if args.all_tabs:
    tabs['statements'] += ['Kartu Kredit', 'Upload Manual', 'PDF OCR Review', 'Spreadsheet Mapping']
    for module in ['ar', 'ap']:
        tabs[module] += ['Matching Workspace', 'Outstanding ' + module.upper(), module.upper() + ' Aging', 'Exception & Review', 'Approval', 'Laporan ' + module.upper()]
    tabs.update({'sap': ['Data Source', 'Test Koneksi', 'Sync Periode', 'Riwayat'], 'master-data': ['Bank', 'Rekening Bank', 'Kartu Kredit'], 'administration': ['Roles', 'Pengguna', 'Menu Permissions', 'Action Permissions', 'Company Access', 'Approval Matrix', 'Audit Trail']})
    tabs['working-capital'] = ['Ringkasan', 'Saldo Cut-off', 'Budget Mingguan', 'Funding Holding', 'Budget vs Actual', 'Laporan']
    tabs['ap'] += ['Pembayaran Holding']
pages = [('dashboard', '/dashboard')]
pages += [(module + '.' + tab, '/workspace/' + module + '?' + urllib.parse.urlencode({'tab': tab})) for module, names in tabs.items() for tab in names]
pending = ['data-dashboard-display-pending', 'data-bank-difference-pending="1"', 'data-bank-gl-pending', 'data-bank-issue-pending', 'data-bank-summary-pending', 'data-ar-analysis-pending', 'data-document-display="PREPARING"', 'data-display-status="PREPARING"', 'data-display-status="REFRESHING"', 'data-display-status="WAITING_MEMORY"']
out = {'scope': 'Actual local HTTP, normal authorized login, isolated audit session selecting company and FAROS Production. GET pages only; no business POST. No claim of browser readiness from HTTP timing.', 'budget_ms': 1000, 'samples': []}
destination = Path(args.output)
destination.parent.mkdir(parents=True, exist_ok=True)
for iteration in range(args.passes):
    for page, path in pages:
        started = time.perf_counter()
        with get(path) as response:
            html = response.read().decode()
            sample = {'page': page, 'pass': iteration + 1, 'http_ms': round((time.perf_counter() - started) * 1000, 2), 'status': response.status, 'server_timing': response.headers.get('Server-Timing'), 'phase': 'preparing' if any(' ' + marker in html for marker in pending) else 'ready', 'bytes': len(html.encode()), 'error_page': 'Permintaan belum dapat diselesaikan' in html, 'redirected': urllib.parse.urlparse(response.url).path != urllib.parse.urlparse(path).path}
        out['samples'].append(sample)
        destination.write_text(json.dumps(out, indent=2), encoding='utf8')
        print(json.dumps(sample), flush=True)
