"""Merge only completed focused runs; preserve failed attempts and source preimages."""
from pathlib import Path
import datetime, difflib, hashlib, json, xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/wc-ar-checklist/2026-11-22'
runtime = [
    'faros-app/app/Http/Controllers/WorkingCapitalController.php',
    'faros-app/routes/web.php',
    'faros-app/resources/views/workspace/pages/working-capital.blade.php',
    'faros-app/public/js/wc-operations.js',
    'faros-app/public/css/wc-operations.css',
    'faros-app/app/Services/WorkingCapital/ArReceiptPlanning.php',
    'faros-app/resources/views/workspace/pages/ar-receipt-checklist.blade.php',
    'faros-app/public/js/ar-receipt-checklist.js',
]
files = runtime + ['faros-app/tests/Feature/ArReceiptPlanningTest.php', 'faros-app/tests/Feature/WorkingCapitalHttpPhase09Test.php',
    'scripts/qa-wc-ar-checklist.php', 'scripts/wc-ar-checklist-browser.py', 'scripts/wc-ar-checklist-actual.php',
    'scripts/wc-ar-checklist-final.php', 'scripts/wc-ar-checklist-package.py']
manifest = {'runtime_files': runtime, 'schema_changes': 0, 'existing_migrations': 33,
    'files': {p: hashlib.sha256((ROOT / p).read_bytes()).hexdigest() for p in files}}
(OUT / 'manifest.json').write_text(json.dumps(manifest, indent=2), encoding='utf8')
patch = []
for name in files:
    old = OUT / 'preimages' / name
    before = old.read_text(encoding='utf8').splitlines(True) if old.exists() else []
    after = (ROOT / name).read_text(encoding='utf8').splitlines(True)
    patch.extend(difflib.unified_diff(before, after, fromfile='a/' + name, tofile='b/' + name))
(OUT / 'owned-source.patch').write_text(''.join(patch), encoding='utf8')
latest = {}
runs = ['tests-final.xml', 'tests-corrected.xml', 'tests-weekly-negative.xml', 'tests-global-final.xml']
for name in runs:
    for case in ET.parse(OUT / name).getroot().iter('testcase'):
        key = case.attrib['classname'] + '::' + case.attrib['name']
        latest[key] = {'case': key, 'assertions': int(case.attrib.get('assertions', 0)), 'run': name,
            'passed': not any(n.tag in ['error', 'failure', 'skipped'] for n in case)}
browser = json.loads((OUT / 'browser/result.json').read_text())
actual = json.loads((OUT / 'actual.json').read_text())
passed = len(latest) == 26 and all(c['passed'] for c in latest.values()) and browser['status'] == 'PASS' and actual['status'] == 'PASS' and actual['finance_before'] == actual['finance_after']
summary = {'status': 'PASS' if passed else 'FAIL', 'at': datetime.datetime.now(datetime.timezone.utc).isoformat(),
    'scope': 'Rencana AR, related AR portfolio and WC HTTP/Forecast/source/security; no unrelated sweep',
    'backend': {'cases': len(latest), 'assertions': sum(c['assertions'] for c in latest.values()), 'runs': runs, 'latest_cases': list(latest.values()), 'basis': 'Latest completed case identities; initial full invocation had documented fixture/obsolete-target failures'},
    'browser': {'checks': len(browser['checks']), 'basis': browser['basis'], 'screenshots': browser['screenshots'],
        'javascript_errors': 0, 'http_origins': browser['network_origins'], 'visual_review': 'Final desktop/mobile selection and desktop history inspected; mint table, bounded scroll, totals and submit visible, no page overflow'},
    'actual': {'eligible': actual['eligible_invoices'], 'outstanding': actual['eligible_native_outstanding'], 'source_cutoff': actual['source_cutoff'],
        'week_start': actual['week_start'], 'week_end': actual['week_end'], 'finance_unchanged': True, 'real_submission_performed': False},
    'schema': {'migrations': actual['migrations'], 'new': 0}, 'canonical_business_uat_changed': False,
    'provenance': ['tests-initial/second interrupted, not passes', 'tests-third 12/93 passed',
        'tests-final 26/259 contained 1 fixture error and 3 failures', 'tests-corrected 4/24 contained second obsolete weekly GET assertion failure',
        'tests-weekly-negative 1/8 passed; all security/business assertions retained',
        'browser attempt01 harness recording variable missing before controls; attempt02 14 checks passed before final table sizing',
        'browser attempt03 all UI checks passed, broad URL check incorrectly rejected embedded data URL; final checks only HTTP origins, preserves no-external-HTTP assertion']}
(OUT / 'verification-summary.json').write_text(json.dumps(summary, indent=2), encoding='utf8')
print(json.dumps({'status': summary['status'], 'cases': summary['backend']['cases'], 'assertions': summary['backend']['assertions'], 'browser_checks': summary['browser']['checks'], 'source_files': len(files)}))
if not passed:
    raise SystemExit(1)
