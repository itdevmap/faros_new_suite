"""Build scoped delivery evidence without restoring dirty shared files."""
from pathlib import Path
import difflib
import hashlib
import json
import subprocess
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'docs/evidence/intake-worker-recurrence/2026-12-12'
EXISTING = json.loads((OUT / 'ownership.json').read_text(encoding='utf-8'))
NEW = [
    'faros-app/app/Services/Intake/IntakeWorkerLauncher.php',
    'faros-app/app/Services/Intake/IntakeWorkerSupervisor.php',
    'faros-app/app/Services/Intake/IntakeWorkerControl.php',
    'faros-app/app/Http/Controllers/IntakeWorkerController.php',
    'faros-app/resources/views/workspace/operations/intake-worker.blade.php',
    'faros-app/tests/Unit/IntakeWorkerSupervisorTest.php',
    'faros-app/tests/Unit/IntakeWorkerLauncherTest.php',
    'faros-app/tests/Feature/IntakeWorkerControlTest.php',
    'faros-app/tests/Feature/RepeatedMetadataCsvTest.php',
    'scripts/intake-worker-recurrence.php',
    'scripts/intake-worker-browser.py',
    'scripts/intake-worker-delivery.py',
]

def write(name, value):
    (OUT / name).write_text(json.dumps(value, indent=2) + '\n', encoding='utf-8')

cases = {}
for name in ['supervisor-tests.xml', 'initial-control-format-tests.xml', 'corrected-format-tests.xml',
             'targeted-tests.xml', 'final-focused-tests.xml', 'security-workflow-tests.xml',
             'final-runtime-tests.xml', 'real-scanner-tests.xml']:
    for case in ET.parse(OUT / name).iter('testcase'):
        status = 'failed' if case.find('failure') is not None or case.find('error') is not None else 'skipped' if case.find('skipped') is not None else 'passed'
        cases[case.get('classname') + '::' + case.get('name')] = {
            'source': name, 'assertions': int(case.get('assertions', 0)), 'status': status}
write('test-verification.json', {
    'unique_cases': len(cases), 'passed': sum(c['status'] == 'passed' for c in cases.values()),
    'skipped': sum(c['status'] == 'skipped' for c in cases.values()),
    'assertions': sum(c['assertions'] for c in cases.values()),
    'failures': sum(c['status'] == 'failed' for c in cases.values()), 'cases': cases})

manifest = []
patch = []
lint = []
php = r'C:\Program Files (x86)\PHP\php-8.5.10\php.exe'
for name in EXISTING + NEW:
    path = ROOT / name
    raw = path.read_bytes()
    baseline = OUT / 'preimages' / name
    old = baseline.read_bytes() if name in EXISTING else b''
    manifest.append({'path': name, 'status': 'modified' if name in EXISTING else 'new',
                     'sha256': hashlib.sha256(raw).hexdigest(),
                     'preimage_sha256': hashlib.sha256(old).hexdigest() if name in EXISTING else None})
    patch.extend(difflib.unified_diff(old.decode('utf-8-sig').splitlines(keepends=True),
                 raw.decode('utf-8-sig').splitlines(keepends=True),
                 fromfile='a/' + name if name in EXISTING else '/dev/null', tofile='b/' + name))
    if name.endswith('.php') and not name.endswith('.blade.php'):
        result = subprocess.run([php, '-l', str(path)], cwd=ROOT, capture_output=True, text=True)
        lint.append({'path': name, 'passed': result.returncode == 0, 'output': result.stdout.strip() + result.stderr.strip()})
write('manifest.json', manifest)
write('php-lint.json', lint)
(OUT / 'owned.patch').write_text(''.join(patch), encoding='utf-8')
if not all(item['passed'] for item in lint):
    raise SystemExit('PHP lint failed; inspect evidence')
print(json.dumps({'owned_files': len(manifest), 'lint_passed': len(lint),
                  **{k: v for k, v in json.loads((OUT / 'test-verification.json').read_text()).items() if k != 'cases'}}))
