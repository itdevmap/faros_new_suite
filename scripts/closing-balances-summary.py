"""Focused test/syntax/ownership evidence; preserve unrelated shared-file work."""
import csv, datetime, difflib, hashlib, json, re, subprocess, xml.etree.ElementTree as ET
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-18/balances-01'
if (OUT / 'completion.json').exists():
    raise RuntimeError('Preserve sealed evidence')
def digest(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()
def save(name, obj):
    (OUT / name).write_text(json.dumps(obj, indent=2), encoding='utf8')

preserved = json.loads((OUT / 'prior-evidence-preservation.json').read_text(encoding='utf8'))
manifests = {}
for row in preserved['files']:
    manifest = manifests.setdefault(row['manifest'], json.loads((ROOT / row['manifest']).read_text(encoding='utf8')))
    files = manifest['files']
    expected = files.get(row['path']) if isinstance(files, dict) else next((r.get('sha256') for r in files if r.get('path') == row['path']), None)
    if isinstance(expected, dict):
        expected = expected.get('sha256')
    row['passed'] = expected is not None and (ROOT / row['path']).is_file() and digest(ROOT / row['path']) == expected
preserved['verified'] = sum(r['passed'] for r in preserved['files'])
preserved['changed'] = [r['path'] for r in preserved['files'] if not r['passed']]
preserved['rechecked_at'] = datetime.datetime.now(datetime.timezone.utc).isoformat()
save('prior-evidence-preservation.json', preserved)
if preserved['changed']:
    raise RuntimeError('Prior sealed evidence changed')

tests = {}
suite_names = ['closing-integrity-final-feature.xml', 'closing-integrity-warm-feature.xml', 'closing-integrity-final-unit.xml', 'related-finance-feature.xml', 'payload-feature.xml', 'buffer-unit.xml', 'native-bank-isolation.xml']
for name in suite_names:
    for case in ET.parse(OUT / name).getroot().iter('testcase'):
        key = case.get('classname', case.get('class', '')) + '::' + case.get('name', '')
        tests[key] = {'id': key, 'passed': not any(case.find(k) is not None for k in ['failure', 'error', 'skipped']), 'assertions': int(case.get('assertions', 0)), 'evidence': name}
save('test-summary.json', {'basis': 'Guarded Testing DB and isolated fixtures; not actual SAP/Finance acceptance.', 'unique_tests': len(tests), 'assertions': sum(t['assertions'] for t in tests.values()), 'passed': sum(t['passed'] for t in tests.values()), 'tests': list(tests.values()), 'failure_history': ['automation-isolation-before.txt: reproduced Closing-created native Bank job before guard; fixed and retested.', 'feature-test-initial.txt: initial command from wrong cwd could not locate vendor; correct-cwd runs passed.']})
if not tests or not all(t['passed'] for t in tests.values()):
    raise RuntimeError('Unresolved focused tests')

actual_path = OUT / 'actual-finance-completed.json'
if actual_path.exists():
    actual = json.loads(actual_path.read_text(encoding='utf8'))
    with (OUT / 'faros-vs-sap-official-status.csv').open('w', newline='', encoding='utf-8-sig') as stream:
        writer = csv.writer(stream)
        writer.writerow(['Company/SBU', 'CompanyDB', 'Period', 'Report', 'Group/COA', 'SAP official value', 'FAROS value', 'Difference', 'Validation status', 'Cause', 'Currency'])
        for company in actual['companies']:
            if company.get('status') == 'SOURCE_MISSING':
                writer.writerow([company['company'], '', '2026-10/2026-11', 'Cash Flow', '', '', '', '', 'DATA NOT AVAILABLE', 'PTI source deferred by user; no active Production SAP source.', ''])
                continue
            for month, period in company['periods'].items():
                values = {k: period[k] for k in ['opening', 'netCash', 'closing']}
                values.update(period['cf'])
                for group, value in values.items():
                    writer.writerow([company['company'], company['company_db'], month, 'Cash Flow', group, '', value, '', 'UNMAPPED' if group == 'unallocated' and value not in ['0.0000', '0.000000'] else 'DATA NOT AVAILABLE', 'Independent official SAP report adapter/template is not accessible. Original journal calculation is separately checked; no official MATCHED claim.' + (' Unallocated classification requires Finance review.' if group == 'unallocated' else ''), company['currency']])

patches, modified, new = [], [], []
for pre in sorted((OUT / 'preimages').rglob('*')):
    if not pre.is_file():
        continue
    rel = pre.relative_to(OUT / 'preimages').as_posix()
    after = (ROOT / rel).read_bytes()
    before = pre.read_bytes()
    actual_pre = pre
    if rel == 'docs/HANDOVER_LOG.md':
        # Other agents appended between initial capture and this task's append.
        # Remove only this task's paired blocks from CURRENT bytes for ownership.
        before = re.sub(rb'\r?\n\r?\n<!-- CLOSING_BALANCES_(?:RECOVERY|COMPLETED)_20261218 -->.*?<!-- /CLOSING_BALANCES_(?:RECOVERY|COMPLETED)_20261218 -->\r?\n', b'', after, flags=re.S)
        actual_pre = OUT / 'ownership-preimages' / rel
        actual_pre.parent.mkdir(parents=True, exist_ok=True)
        actual_pre.write_bytes(before)
        save('handover-ownership-provenance.json', {'basis': 'Current shared bytes minus ONLY paired Closing balances task markers; preserves other-agent appends and original initial/at-append preimages.', 'initial_sha256': digest(pre), 'at_append_sha256': digest(OUT / 'preimages-at-append' / rel), 'ownership_baseline_sha256': digest(actual_pre)})
    if before == after:
        continue
    modified.append({'path': rel, 'preimage': actual_pre.relative_to(ROOT).as_posix(), 'before_sha256': hashlib.sha256(before).hexdigest(), 'sha256': digest(ROOT / rel)})
    patches.append(b''.join(difflib.diff_bytes(difflib.unified_diff, before.splitlines(True), after.splitlines(True), fromfile=('a/' + rel).encode(), tofile=('b/' + rel).encode())))

new_paths = [ROOT / 'faros-app/app/Services/Closing' / (n + '.php') for n in ['ClosingDecimal', 'ClosingBackfillContinuation', 'ClosingSnapshotPublication', 'ClosingJournalBalancePolicy', 'ClosingLedgerHistory', 'ClosingCashJournalIndex', 'ClosingPublicationIntegrity']]
new_paths += [ROOT / 'faros-app/tests/Unit/ClosingDecimalTest.php', ROOT / 'faros-app/tests/Unit/ClosingLedgerHistoryTest.php', ROOT / 'faros-app/tests/Unit/ClosingCashJournalIndexTest.php', ROOT / 'docs/reviews/CLOSING_BALANCES_20261218.md']
new_paths += sorted((ROOT / 'scripts').glob('closing-balances-*'))
for path in new_paths:
    if not path.is_file():
        continue
    rel = path.relative_to(ROOT).as_posix()
    new.append({'path': rel, 'sha256': digest(path)})
    patches.append(b''.join(difflib.diff_bytes(difflib.unified_diff, [], path.read_bytes().splitlines(True), fromfile=b'/dev/null', tofile=('b/' + rel).encode())))
(OUT / 'owned.patch').write_bytes(b''.join(patches))
r = subprocess.run(['git', 'apply', '--reverse', '--check', '--whitespace=nowarn', str(OUT / 'owned.patch')], cwd=ROOT, capture_output=True)
save('ownership.json', {'modified': modified, 'new': new, 'reverse_check_passed': r.returncode == 0, 'reverse_check_output': (r.stdout + r.stderr).decode('utf8', errors='replace'), 'schema_change': False})
if r.returncode:
    raise RuntimeError('Ownership patch reverse check failed')
syntax = []
for row in modified + new:
    path = ROOT / row['path']
    if path.suffix != '.php' or path.name.endswith('.blade.php'):
        continue
    r = subprocess.run(['php', '-l', str(path)], cwd=ROOT, capture_output=True)
    syntax.append({'path': row['path'], 'passed': r.returncode == 0, 'output': (r.stdout + r.stderr).decode('utf8', errors='replace').strip()})
save('syntax-final.json', syntax)
if not all(t['passed'] for t in syntax):
    raise RuntimeError('Syntax failure')
print(json.dumps({'tests': len(tests), 'assertions': sum(t['assertions'] for t in tests.values()), 'modified': len(modified), 'new': len(new), 'syntax': len(syntax), 'reverse_check': True}))
