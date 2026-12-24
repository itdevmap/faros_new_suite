"""Seal-ready source/test/preservation manifest. Never converts technical evidence to Finance approval."""
import difflib
import hashlib
import json
from pathlib import Path
import subprocess
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-17/automatic-01'
if (OUT / 'engineering-seal.json').exists():
    raise RuntimeError('Engineering seal exists; preserve the delivered bundle')
if 'PENDING_FINAL_TEST_RESULTS' in (ROOT / 'docs/reviews/CLOSING_AUTOMATIC_20261217.md').read_text(encoding='utf-8'):
    raise RuntimeError('Complete the handover with final test evidence before sealing')


def read(path):
    raw = path.read_bytes()
    return json.loads(raw.decode('utf-16' if raw.startswith(b'\xff\xfe') else 'utf-8-sig'))


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


latest = {}
history = []
ordered = ['full-regression-512m.xml', 'closing-tests.xml', 'counterpart-readonly-final.xml', 'closing-unit-final.xml',
           'storage-reserve-unit.xml', 'closing-feature-final.xml', 'closing-unit-final-v2.xml', 'closing-feature-final-v2.xml',
           'related-sap-final.xml', 'dashboard-purpose-final.xml', 'regression-failures-recheck.xml', 'regression-baseline-recheck.xml']
for name in ordered:
    path = OUT / name
    if not path.exists():
        if name in ['full-regression-512m.xml', 'closing-unit-final-v2.xml', 'closing-feature-final-v2.xml', 'dashboard-purpose-final.xml']:
            raise RuntimeError('Required suite not finished: ' + name)
        continue
    # Baseline reproduction records are not a replacement for current-source outcomes.
    baseline = name == 'regression-baseline-recheck.xml'
    for case in ET.parse(path).getroot().iter('testcase'):
        key = case.get('classname', case.get('class', '')) + '::' + case.get('name', '')
        problems = [x for x in ['failure', 'error', 'skipped'] if case.find(x) is not None]
        entry = {'id': key, 'passed': not problems, 'assertions': int(case.get('assertions', 0)), 'evidence': name, 'issues': problems}
        if problems:
            history.append(entry)
        if not baseline:
            latest[key] = entry
browser = read(OUT / 'browser-final/browser.json')
closing = [x for x in latest.values() if x['id'].split('::')[0].replace('\\', '.').split('.')[-1].startswith('Closing')]
summary = {'provenance': 'Guarded Testing DB, HTTP fakes and synthetic signed fixtures; actual SAP evidence is separate, no business UAT.',
           'unique_tests': len(latest), 'passed': sum(x['passed'] for x in latest.values()), 'assertions': sum(x['assertions'] for x in latest.values()),
           'unresolved': [x for x in latest.values() if not x['passed']], 'failure_history': history, 'tests': list(latest.values()),
           'closing_tests': len(closing), 'closing_failed': sum(not x['passed'] for x in closing), 'closing_assertions': sum(x['assertions'] for x in closing),
           'browser_checks': len(browser['checks']), 'browser_failed': sum(not x['passed'] for x in browser['checks'])}
(OUT / 'test-summary.json').write_text(json.dumps(summary, indent=2), encoding='utf-8')

baseline = read(OUT / 'baseline.json')
changed = [p for p, h in baseline.items() if not (ROOT / p).is_file() or digest(ROOT / p) != h]
preservation = {'checked': len(baseline), 'unchanged': not changed, 'changed': changed}
(OUT / 'preservation-final.json').write_text(json.dumps(preservation, indent=2), encoding='utf-8')

plan = read(OUT / 'owned-file-plan.json')
extra = ['docs/reviews/CLOSING_AUTOMATIC_20261217.md', 'scripts/closing-auto-engineering-seal.php', 'scripts/closing-auto-engineering-summary.py',
         'faros-app/app/Services/Closing/ClosingStorageCapacity.php', 'faros-app/tests/Unit/ClosingStorageCapacityTest.php']
plan['new'] = sorted(set(plan['new'] + extra))
paths = {m['path']: m for m in plan['modified']}
for file in ['00_START_HERE/README.md', 'docs/CODEX_READ_FIRST.md', 'docs/CURRENT_PHASE.md', 'docs/DECISION_LOG.md', 'docs/HANDOVER_LOG.md']:
    preimage = OUT / 'preimages' / file
    if preimage.exists():
        paths[file] = {'path': file, 'preimage': preimage.relative_to(ROOT).as_posix(), 'before_sha256': digest(preimage)}
patches = []
for rel, entry in paths.items():
    # Shared historical docs contain mixed legacy bytes. Preserve them exactly;
    # this task only owns its marker, not an encoding migration.
    before = (ROOT / entry['preimage']).read_bytes().splitlines(True)
    after = (ROOT / rel).read_bytes().splitlines(True)
    patches.extend(difflib.diff_bytes(difflib.unified_diff, before, after, fromfile=('a/' + rel).encode(), tofile=('b/' + rel).encode()))
for rel in plan['new']:
    patches.extend(difflib.diff_bytes(difflib.unified_diff, [], (ROOT / rel).read_bytes().splitlines(True), fromfile=b'/dev/null', tofile=('b/' + rel).encode()))
patch = OUT / 'owned.patch'
patch.write_bytes(b''.join(patches))
r = subprocess.run(['git', 'apply', '--reverse', '--check', '--ignore-space-change', str(patch)], cwd=ROOT, capture_output=True, text=True)
(OUT / 'rollback-check.json').write_text(json.dumps({'exit_code': r.returncode, 'stderr': r.stderr, 'method': 'reverse --check only; no working files changed'}, indent=2))
if r.returncode:
    raise RuntimeError('Owned rollback patch needs review')

owned = set(paths) | set(plan['new'])
evidence = {p.relative_to(ROOT).as_posix() for p in OUT.rglob('*') if p.is_file() and p.name not in ['delivery-manifest.json', 'engineering-seal.json']}
files = [{'path': rel, 'sha256': digest(ROOT / rel), 'ownership': 'task-owned-change' if rel in owned else 'this-run-evidence'} for rel in sorted(owned | evidence)]
manifest = {'at': __import__('datetime').datetime.now(__import__('datetime').timezone.utc).isoformat(), 'status': 'FINANCIAL_ACCEPTANCE_BLOCKED',
            'official_report_matched': False, 'financial_approval': False, 'sap_business_or_configuration_writes': 0, 'new_role_grants': False,
            'schema': 'Three additive local tables and five parallel SQL triggers; existing publications/integrity triggers retained.',
            'rollback_constraint': 'Retain publication-purpose compatibility while closing_period publications exist; preserve populated facts/state/generations/audit.',
            'preservation': preservation,
            'counts': {'closing_tests': summary['closing_tests'], 'closing_assertions': summary['closing_assertions'], 'closing_failed': summary['closing_failed'],
                       'unique_tests': summary['unique_tests'], 'unresolved_tests': len(summary['unresolved']), 'assertions': summary['assertions'],
                       'browser_checks': summary['browser_checks'], 'browser_failed': summary['browser_failed'], 'active_companies': 4, 'production_sources': 3,
                       'pnl_candidates': 870, 'pnl_unmapped': 536, 'official_sap_matches': 0}, 'files': files}
(OUT / 'delivery-manifest.json').write_text(json.dumps(manifest, indent=2), encoding='utf-8')
print(json.dumps({'counts': manifest['counts'], 'preservation': preservation, 'files': len(files), 'rollback_check': r.returncode}))
