from pathlib import Path
import difflib, hashlib, json, shutil, subprocess, xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/initial-access-recovery/2026-12-15'
assert not (OUT / 'delivery-manifest.json').exists()
cases = ET.parse(OUT / 'focused-verified.xml').getroot().findall('.//testcase')
assert len(cases) == 26 and sum(int(c.get('assertions', '0')) for c in cases) == 412
assert all(not list(c) for c in cases)
checks = json.loads((OUT / 'browser-checks.json').read_text())['checks']
assert len(checks) == 28 and all(c['passed'] for c in checks)
startup = json.loads((OUT / 'startup-contract-tests.json').read_text(encoding='utf-8-sig'))
assert len(startup) == 7 and all(c['passed'] for c in startup)

shared = ['docs/CURRENT_PHASE.md', 'docs/DECISION_LOG.md', 'docs/HANDOVER_LOG.md', 'docs/architecture/SECURITY_AUTH_AUDIT.md']
body = '''15 December2026: authorized initial-access500 recovery and startup/readiness repair delivered locally. Web8871 active but intended MySQL8 loopback3307 stopped; PDO2002 during DB session/cache initialization reproduced500 on root/login/dashboard. Existing MySQL8.4.3/config/data restored with upgrade disabled and loopback binding, ready08.22.55WIB; MySQL5.5 service3306 preserved. No proven corruption/reboot-specific cause or credential expiry. No data reset, schema/role/source/approval change, SAP business write, new migration or phase;38existing migrations retained.

Launcher now validates exact local/Testing DB config and readiness before views/workers/web, can start only the verified existing Laragon8.4.3 engine/data under exclusive .runtime mutex, preserves occupied port/engine, waits45s, and refuses invalid credentials/config/schema/unsafe directives without initialization or account changes. No new OS service/logon task. Direct URL access does not itself start the database; use START_FAROS_APP.ps1 for startup.

Connectivity-only PDO/nested QueryException response is stateless mint503/JSON with sanitized operational telemetry, no SQL/bind/session secret reporting, explicit HTTP denials retained. Manual GET reload; no automatic POST/form replay. Session encryption, CSRF,120/15serialization, auth and finance/source/approval checks retained. Existing authorized workers may resume original queued work after DB recovery.

26focused feature tests/412assertions,7mocked launcher contracts and28native Chrome checks PASS;6captures, actual login desktop and synthetic POST mobile inspected. Actual root/login200throughredirect and protected dashboard login redirect; Local/Testing DB READY/idempotent. Synthetic outage views use0DBqueries/0SAPHTTP and did not stop healthy DB. Initial two fixture failures corrected with checks retained; initial browser15s timeout retained then40s bounded run passed. No logged-in finance/live SAP/Production SLA/reboot UAT claim; canonical UAT unchanged. Some concurrent HTTP samples queued8-16s despite50-65msapplication login telemetry, outside this availability repair.

Impact only initial access/login/session/launcher and direct auth/security/error flows. Prior Dashboard1 performance and Dashboard2 analysis preserved; no new Dashboard2 stability claim. Review docs/reviews/INITIAL_ACCESS_RECOVERY_20261215.md; guide docs/guides/INITIAL_ACCESS_RECOVERY.md; preimages/manifest/reverse-checked owned.patch/evidence docs/evidence/initial-access-recovery/2026-12-15. Signed system engineering completion binds the manifest, not a human login/approval. Rollback owned hunks only; retain data/sessions/credentials/audit and healthy existing services/workers. Existing authorized maintenance, no repeated phase approval gate.'''
block = ('\n\n<!-- INITIAL_ACCESS_RECOVERY_20261215 -->\n' + body + '\n<!-- /INITIAL_ACCESS_RECOVERY_20261215 -->\n').encode()
for name in shared:
    p = ROOT / name
    old = p.read_bytes()
    assert b'<!-- INITIAL_ACCESS_RECOVERY_20261215 -->' not in old
    shutil.copyfile(p, OUT / 'preimages' / name.replace('/', '__'))
    with p.open('ab') as f:
        f.write(block)  # Preserve legacy bytes and all unrelated handover text.

files = [
    'START_FAROS_APP.ps1', 'faros-app/bootstrap/app.php', 'faros-app/app/Http/Middleware/RequestIdentifier.php',
    'faros-app/app/Support/DatabaseUnavailableResponse.php', 'faros-app/resources/views/errors/database-unavailable.blade.php',
    'faros-app/public/js/database-recovery.js', 'scripts/faros-database-health.php', 'scripts/ensure-faros-local-database.ps1',
    'faros-app/tests/Feature/DatabaseUnavailableResponseTest.php', 'scripts/test-local-database-startup.ps1',
    'scripts/initial-access-render.php', 'scripts/initial-access-browser.py', 'scripts/initial-access-delivery.py',
    'scripts/initial-access-completion.php', 'docs/guides/INITIAL_ACCESS_RECOVERY.md', 'docs/reviews/INITIAL_ACCESS_RECOVERY_20261215.md',
] + shared
patch = b''
for name in files:
    pre = OUT / 'preimages' / name.replace('/', '__')
    old = pre.read_bytes() if pre.exists() else b''
    new = (ROOT / name).read_bytes()
    diff = difflib.unified_diff(old.decode('utf8', 'surrogateescape').splitlines(keepends=True),
                                new.decode('utf8', 'surrogateescape').splitlines(keepends=True),
                                fromfile='a/' + name if pre.exists() else '/dev/null', tofile='b/' + name)
    patch += ''.join(diff).encode('utf8', 'surrogateescape')
(OUT / 'owned.patch').write_bytes(patch)
result = subprocess.run(['git', 'apply', '--check', '--reverse', str(OUT / 'owned.patch')], cwd=ROOT, capture_output=True, text=True)
(OUT / 'patch-check.txt').write_text(result.stdout + result.stderr)
assert result.returncode == 0, result.stderr
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
manifest = {'date': '2026-12-15', 'tests': 26, 'assertions': 412, 'startup_contracts': 7, 'browser_checks': 28,
            'files': [{'path': f, 'sha256': sha(ROOT / f)} for f in files],
            'evidence': [{'path': str(p.relative_to(ROOT)).replace('\\', '/'), 'sha256': sha(p)} for p in sorted(OUT.iterdir()) if p.is_file() and p.name not in ['delivery-manifest.json', 'completion.json']]}
(OUT / 'delivery-manifest.json').write_text(json.dumps(manifest, indent=2), encoding='utf8')
print(json.dumps({'owned_files': len(files), 'reverse_patch_check': 'PASS', 'tests': 26, 'assertions': 412, 'startup_contracts': 7, 'browser_checks': 28}))
