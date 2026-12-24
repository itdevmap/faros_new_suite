"""Render retained audit worklists and latest unique test outcomes; never invent SAP values."""
import csv, hashlib, json
from pathlib import Path
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-17/actual-validation'
latest = {}
history = []
for path in sorted(OUT.glob('*.xml')):
    for case in ET.parse(path).getroot().iter('testcase'):
        if any(case.find(x) is not None for x in ['failure', 'error']):
            history.append({'id': case.get('classname', case.get('class', '')) + '::' + case.get('name', ''), 'evidence': path.name})
for name in ['related-regression.xml', 'closing-filter-suite.xml', 'role-regression-final.xml', 'sap-boundary.xml', 'filter-final-unit-last.xml', 'final-financial-regression.xml']:
    for case in ET.parse(OUT / name).getroot().iter('testcase'):
        key = case.get('classname', case.get('class', '')) + '::' + case.get('name', '')
        passed = not any(case.find(x) is not None for x in ['failure', 'error', 'skipped'])
        entry = {'id': key, 'passed': passed, 'assertions': int(case.get('assertions', 0)), 'evidence': name}
        latest[key] = entry
summary = {'provenance': 'Guarded Testing DB; synthetic signed publications and HTTP fakes. No actual SAP financial UAT.',
           'unique_tests': len(latest), 'passed': sum(x['passed'] for x in latest.values()),
           'assertions': sum(x['assertions'] for x in latest.values()), 'unresolved': [x for x in latest.values() if not x['passed']],
           'earlier_failures_superseded': history, 'tests': list(latest.values())}
(OUT / 'test-summary.json').write_text(json.dumps(summary, indent=2), encoding='utf8')

with (OUT / 'coa-mapping-review.csv').open('w', newline='', encoding='utf8') as f:
    w = csv.writer(f)
    w.writerow(['Company/SBU', 'CompanyDB', 'Environment', 'Source ID', 'COA', 'SAP AccountType', 'Provisional P&L group', 'CashAccount candidate', 'CashFlowRelevant', 'Status', 'Evidence'])
    for p in sorted(OUT.glob('actual-v3-source-*.json')):
        d = json.loads(p.read_text())
        for code, a in d['account_mapping'].items():
            status = 'UNMAPPED' if a['type'] in ['at_Revenues', 'at_Expenses'] and not a['group'] else 'NEED CONFIRMATION'
            w.writerow([d['company'], d['source']['company_db'], d['source']['environment'], d['source']['id'], code, a['type'], a['group'], a['cash_account'], a['cash_flow_relevant'], status, d['audit_id']])

with (OUT / 'udf-distribution.csv').open('w', newline='', encoding='utf8') as f:
    w = csv.writer(f)
    w.writerow(['CompanyDB', 'Environment', 'Source ID', 'Field', 'Y', 'N', 'NULL', 'Missing', 'Other', 'COA total'])
    for p in sorted(OUT.glob('actual-v3-source-*.json')):
        d = json.loads(p.read_text())
        for field, counts in d['distribution'].items():
            if field.startswith(('U_AA_CF_', 'U_AA_LB_')):
                w.writerow([d['source']['company_db'], d['source']['environment'], d['source']['id'], field,
                            *[counts.get(k, 0) for k in ['Y', 'N', '(null)', '(missing)']],
                            sum(v for k, v in counts.items() if k not in ['Y', 'N', '(null)', '(missing)']), d['coa_count']])

checks = []
for p in sorted(OUT.glob('engine-v3-source-*.json')):
    engine = json.loads(p.read_text())
    if engine['status'] != 'INTERNAL_ARITHMETIC_ONLY':
        continue
    actual = json.loads((OUT / f"actual-v3-source-{engine['source_id']}.json").read_text())
    for month, period in engine['periods'].items():
        for group, value in period['partial_pl_groups_diagnostic_only'].items():
            expected = actual['periods'][month]['pl_groups_provisional'][group]
            checks.append({'source_id': engine['source_id'], 'month': month, 'group': group, 'engine_partial': value,
                           'audited_ledger_partial': expected, 'arithmetic_equal': value == expected})
result = {'official_sap_report_comparison': False, 'financial_approval': False, 'checks': checks,
          'explanation': 'Internal partial group arithmetic after confirmed closing exclusion. Missing mapping/types keep statements and KPI unavailable.'}
(OUT / 'pnl-arithmetic.json').write_text(json.dumps(result, indent=2), encoding='utf8')

baseline = json.loads((OUT / 'ui-baseline.json').read_text())
ui = {p: hashlib.sha256((ROOT / p).read_bytes()).hexdigest() == checksum for p, checksum in baseline.items()}
(OUT / 'ui-unchanged.json').write_text(json.dumps(ui, indent=2), encoding='utf8')
print(json.dumps({'tests': summary['unique_tests'], 'passed': summary['passed'], 'assertions': summary['assertions'],
                  'pnl_arithmetic_checks': len(checks), 'pnl_unequal': sum(not c['arithmetic_equal'] for c in checks), 'ui_unchanged': all(ui.values())}))
