"""Anonymous local HTTP checks only; no credentials, cookies or financial action."""
import datetime, json, subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-18/balances-01'
checks = []
for path, expected in [('/login', '200'), ('/css/closing.css', '200'), ('/closing', '302')]:
    result = subprocess.run(['curl.exe', '--noproxy', '*', '--max-time', '10', '--silent', '--output', 'NUL', '--write-out', '%{http_code} %{time_total}', 'http://127.0.0.1:8871'+path], capture_output=True, text=True)
    parts = result.stdout.strip().split()
    checks.append({'path': path, 'method': 'GET', 'http_status': parts[0] if parts else None, 'seconds': float(parts[1]) if len(parts) == 2 else None, 'expected': expected, 'passed': result.returncode == 0 and parts and parts[0] == expected})
record = json.loads((OUT / 'web-runtime-readiness.json').read_text(encoding='utf8'))
record['rechecked_at'] = datetime.datetime.now(datetime.timezone.utc).isoformat()
record['user_confirmed_url'] = 'http://127.0.0.1:8871'
record['rechecks'] = checks
record['status'] = 'HTTP_PUBLIC_ENDPOINTS_AVAILABLE' if all(c['passed'] for c in checks) else 'HTTP_RECHECK_INCOMPLETE'
record['cause'] = 'Earlier timeout cause remains unproven. User confirmed service active; subsequent direct HTTP checks are recorded separately.'
record['required_action'] = 'No replacement listener needed. Authenticated controller/display checks are separate from browser login and official SAP reconciliation.' if all(c['passed'] for c in checks) else 'Inspect the failed endpoint through existing runtime procedure; do not reset data or workers.'
(OUT / 'web-runtime-readiness.json').write_text(json.dumps(record, indent=2)+'\n', encoding='utf8')
print(json.dumps({'status':record['status'],'checks':checks},indent=2))
if not all(c['passed'] for c in checks):
    raise SystemExit(1)
