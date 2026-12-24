"""Actual HTTP detail while the same actor row is locked. No row is modified."""
from pathlib import Path
import http.cookiejar, json, re, subprocess, time, urllib.parse, urllib.request

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-23/detail-fast-01'
assert not (OUT / 'actor-lock-http.json').exists()
sample = next(t for t in json.loads((OUT / 'actual.json').read_text())['tasks'] if t['kind'] == 'detail' and t['filter']['target'].endswith(':109:out') and 'variant' not in t)
c = json.loads(subprocess.check_output(['php', str(ROOT / 'scripts/closing-detail-fast-session.php'), '4'], cwd=ROOT))
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
cookie_header = c['name'] + '=' + urllib.parse.quote(c['value'])
params = {'tab': 'cash-flow', 'end_month': sample['input']['end_month'], 'company_ids[0]': sample['scope']['ids'][0], 'currency': sample['input']['currency'], 'target': sample['filter']['target'], 'page': 1}
url = 'http://127.0.0.1:8871/closing/detail?' + urllib.parse.urlencode(params)
def get():
    start = time.perf_counter(); r = op.open(urllib.request.Request(url, headers={'Cookie': cookie_header, 'Accept': 'application/json'}), timeout=30)
    body = json.loads(r.read()); return r, body, time.perf_counter() - start

start = time.monotonic()
while True:
    r, body, elapsed = get()
    if r.status == 200: break
    if r.status != 202 or time.monotonic() - start > 900: raise RuntimeError('Preflight source not ready')
    time.sleep(5)
lock = subprocess.Popen(['php', str(ROOT / 'scripts/closing-detail-fast-actor-lock.php'), '4'], cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
try:
    if lock.stdout.readline().strip() != 'LOCKED': raise RuntimeError('Controlled lock was not acquired')
    r, body, elapsed = get()
    still_held = lock.poll() is None
    result = {'http_status': r.status, 'elapsed_seconds': round(elapsed, 3), 'actor_lock_still_held_when_response_arrived': still_held,
              'count': body.get('count'), 'report_total': body.get('report_total'), 'request_id': r.headers.get('X-Request-ID'),
              'passed': r.status == 200 and elapsed <= 5 and still_held and body.get('report_total') == sample['expected'],
              'preflight_preparation_seconds': round(time.monotonic() - start, 3), 'row_changed': False, 'sap_requests': 0}
finally:
    (OUT / 'actor-lock.release').write_text('Release only this bounded diagnostic transaction.\n')
    lock.communicate(timeout=20)
(OUT / 'actor-lock-http.json').write_text(json.dumps(result, indent=2))
page_url = 'http://127.0.0.1:8871/closing?' + urllib.parse.urlencode({k: v for k, v in params.items() if k not in ['target', 'page']})
html = op.open(urllib.request.Request(page_url, headers={'Cookie': cookie_header}), timeout=30).read().decode()
token = re.search(r'<meta name="csrf-token" content="([^"]+)"', html).group(1)
op.open(urllib.request.Request('http://127.0.0.1:8871/logout', data=urllib.parse.urlencode({'_token': token}).encode(), headers={'Cookie': cookie_header}), timeout=30).read()
print(json.dumps(result))
if not result['passed']: raise RuntimeError('Actor-lock HTTP latency failed')
