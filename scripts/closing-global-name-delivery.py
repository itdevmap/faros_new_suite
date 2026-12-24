"""Record only this delivery; preserve mixed-encoding shared documentation."""
from pathlib import Path
import difflib
import hashlib
import json
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
rel = Path('docs/evidence/closing/2026-12-23/global-name-policy-01')
out = root / rel
marker = 'CLOSING_GLOBAL_NAME_POLICY_20261223'
counts = []
for name in ('feature-final.xml', 'unit-final.xml'):
    suite = ET.parse(out / name).getroot().find('testsuite')
    row = {key: int(suite.attrib[key]) for key in ('tests', 'assertions', 'errors', 'failures', 'skipped')}
    assert not any(row[key] for key in ('errors', 'failures', 'skipped'))
    counts.append(dict(file=name, **row))
tests = sum(row['tests'] for row in counts)
assertions = sum(row['assertions'] for row in counts)
actual = json.loads((out / 'actual-sources.json').read_text())
assert all(row['policy_active'] for row in actual['sources'])
assert all(row['posted_coa_blockers'] == 0 for row in actual['sources'] if row['environment'] == 'Production')
summary = dict(backend_tests=tests, assertions=assertions, suites=counts,
               actual_sources=len(actual['sources']), registered_active_companies=len(actual['companies']),
               financial_pnl_complete=False, sap_http_requests=actual['sap_http_requests'],
               financial_writes=actual['financial_writes'], ui_changed=False,
               live_browser_verified=False, schema_changes=0)
(out / 'verification-summary.json').write_text(json.dumps(summary, indent=2) + '\n')

owned = {
    'ClosingPnlNamePolicy.php': 'faros-app/app/Services/Closing/ClosingPnlNamePolicy.php',
    'closing.php': 'faros-app/config/closing.php',
    'ClosingReportTest.php': 'faros-app/tests/Feature/ClosingReportTest.php',
}
patch = ''
for before, after in owned.items():
    patch += ''.join(difflib.unified_diff(
        (out / 'preimages' / before).read_text().splitlines(True),
        (root / after).read_text().splitlines(True),
        fromfile='a/' + after, tofile='b/' + after))
(out / 'owned.patch').write_text(patch)

review = f'''

## Completed delivery — {marker}

Global signed default is active for all current and future registered companies/sources in Testing and Production. The runtime default contains no company/source whitelist. Each use binds company, source, version, environment and CompanyDB to the current source. Existing valid PMI source-specific policy and explicit per-COA decisions retain precedence. Stale overrides and unauthenticated settings fail closed. Names are classified only inside each source's own COA hierarchy. Unknown names remain incomplete.

Owned runtime files: `faros-app/app/Services/Closing/ClosingPnlNamePolicy.php`, `faros-app/config/closing.php`. Focused additions: `faros-app/tests/Feature/ClosingReportTest.php`. Helpers: `scripts/closing-global-name-apply.php`, `scripts/closing-global-name-verify.php`, `scripts/closing-global-name-delivery.py`, `scripts/closing-global-name-seal.php`. Shared documentation receives appended task sections only. Exact runtime/test changes are in `owned.patch`; pre-existing unrelated changes are retained. One authenticated private deployment setting appended, no credentials copied. No migration or resource/worker tuning.

Verification: {tests} backend tests / {assertions} assertions passed; exact JUnit files are `feature-final.xml` and `unit-final.xml`. Coverage includes future company/source onboarding after policy installation, Production binding, company/source isolation with identical COA codes, explicit override precedence, tampered/unsigned config rejection, stale override rejection, RBAC, consolidated arithmetic, period selection and existing journal rules. No SAP HTTP requests in the retained-source verification. Test fixture accounts are confined to the test database.

Actual retained November 2026 data: SMA Production 78, PMI Production 84 and MAP Production 26 activity accounts; zero posted-COA mapping blockers in each. Four active registered companies currently exist: SMA, PTI, PMI, MAP. PTI has no active SAP source; its future source inherits the default. SMA Testing lacks period coverage. This is not a claim that 13 companies have been loaded. Complete financial P&L remains blocked by original journal-type evidence; no journal is assumed regular/closing and no missing balance is manufactured. Reports remain subject to source freshness and permissions.

Relationship (unchanged): Company -> SapDataSource -> own COA/journal snapshot -> Closing report; authenticated global policy AuditEvent -> dynamic source binding -> name/hierarchy classification, with explicit COA/source overrides first. No new table or ERD edge is required.

Manual guide: open Closing, choose an authorized company/source and period, then Profit & Loss. A new company needs its normal authorized SAP source setup and retained sync data, but no new name-policy company-ID registration. Inspect account drill-down and incomplete-evidence reasons. Explicit mappings remain available where a name is ambiguous. Finance approval is separate. A changed source-specific override must be reauthorized rather than silently bypassed.

UI markup/styles are unchanged; native report responses are exercised by feature tests. No new screenshot or authenticated browser pass is claimed for this backend-only extension. Prior shared-component visual evidence: `docs/evidence/closing/2026-12-23/pmi-name-mapping-01/pmi-name-accounts-1440.png` and `pmi-name-accounts-390.png`; those historical screenshots do not prove this delivery's live web availability. No full-application/UAT sweep, phase advance, SAP write-back or financial approval.

Rollback: disable only FAROS_CLOSING_PNL_NAME_DEFAULT through an authenticated configuration action, retain its historical audit event, and reverse the reviewed owned patch only if required. Never restore the full dirty worktree or reset .env. This returns other sources to previous configuration while preserving the PMI override. Completion receipt records the delivery manifest and authenticated engineering audit, not financial approval.
'''
paths = [
    'docs/reviews/CLOSING_GLOBAL_NAME_POLICY_20261223.md',
    'docs/guides/CLOSING.md',
    'docs/HANDOVER_LOG.md',
]
for index, name in enumerate(paths):
    path = root / name
    previous = path.read_bytes()
    if marker.encode() not in previous:
        content = review if index == 0 else f'''

## {marker}

P&L name/hierarchy classification now applies to every registered and future company via an authenticated global default. Existing source/per-COA overrides retain precedence; no company-ID whitelist or additional onboarding mapping is needed. Normal source setup, permissions and verified journal evidence remain required. Retained November Production data: SMA 78, PMI 84, MAP 26 activity accounts, each with zero posted-COA mapping blockers. PTI has no source; SMA Testing lacks period coverage. Official P&L remains incomplete pending original SAP journal-type evidence.

{tests} backend tests / {assertions} assertions passed, including future-company fixtures, Production, scope isolation, RBAC, tampering and override negatives. No migration, SAP write, financial approval, UI redesign or live-browser claim. Impact: Closing P&L, its account drill-down and consolidated grouping only. Manual use, owned file list, unchanged relationships, rollback and limitations: `docs/reviews/CLOSING_GLOBAL_NAME_POLICY_20261223.md`. Evidence: `docs/evidence/closing/2026-12-23/global-name-policy-01/`.
'''
        with path.open('ab') as handle:
            handle.write(content.encode('utf-8'))

files = list(owned.values()) + paths + [
    'scripts/closing-global-name-apply.php', 'scripts/closing-global-name-verify.php',
    'scripts/closing-global-name-delivery.py', 'scripts/closing-global-name-seal.php',
]
files += [str(p.relative_to(root)).replace('\\', '/') for p in out.rglob('*')
          if p.is_file() and p.name not in ('manifest.json', 'completion.json')]
manifest = {'task': marker, 'files': {
    name: hashlib.sha256((root / name).read_bytes()).hexdigest() for name in sorted(set(files))
}}
(out / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
print(json.dumps(summary, indent=2))
