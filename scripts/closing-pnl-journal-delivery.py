"""Append delivery notes and hash only task-owned artifacts."""
from pathlib import Path
import difflib, hashlib, json
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
out = root / 'docs/evidence/closing/2026-12-23/pnl-journal-reference-01'
marker = 'CLOSING_PNL_JOURNAL_REFERENCES_20261223'
owned = {
    'ClosingReport.php': 'faros-app/app/Services/Closing/ClosingReport.php',
    'index.blade.php': 'faros-app/resources/views/closing/index.blade.php',
    'ClosingPnlActivityTest.php': 'faros-app/tests/Unit/ClosingPnlActivityTest.php',
}
patch = ''
for before, after in owned.items():
    patch += ''.join(difflib.unified_diff((out / 'preimages' / before).read_text().splitlines(True), (root / after).read_text().splitlines(True), fromfile='a/'+after, tofile='b/'+after))
(out / 'owned.patch').write_text(patch)
totals = {'tests': 0, 'assertions': 0}
for name in ('unit.xml', 'feature.xml'):
    suite = ET.parse(out / name).getroot().find('testsuite')
    assert all(int(suite.attrib[k]) == 0 for k in ('errors', 'failures', 'skipped'))
    for key in totals:
        totals[key] += int(suite.attrib[key])
browser = json.loads((out / 'browser.json').read_text())
assert browser['passed'] == len(browser['checks']) == 8
actual = json.loads((out / 'actual.json').read_text())
assert actual['journal_count'] == 44
summary = dict(**totals, browser_replay_checks=8, authenticated_http=False, journals=44, schema_changes=0, sap_requests=0, financial_writes=0)
(out / 'verification-summary.json').write_text(json.dumps(summary, indent=2)+'\n')
note = f'''

## Delivery — {marker}

Implemented a directly visible scrollable journal-reference table before P&L account activity. Columns: company, CompanyDB, environment/source, original SAP JdtNum, posting date DD/MM/YYYY, current vs previous period, affected P&L line count. One row per source/journal; identical journal numbers in different sources are retained separately. Only original-type failures that actually block P&L are listed. Zero-value nonblocking lines, known closing types and unrelated cash-flow/trend reads do not create diagnostic entries. Partial consolidated scope may still display references from available authorized members without claiming full completeness. No fake SAP URL or ambiguous invoice-number alias.

Reuse: the existing authenticated ClosingSource line iterator inside the worker report pass; no second scan, new HTTP endpoint, SAP call or schema. Existing route/service scope authorization and successful-read audit remain mandatory. ClosingDisplay already hashes ClosingReport; the new result field is therefore version-invalidated through normal prepared-report handling. No global cache purge or worker resource increase. Source and evidence relationships remain Company -> SAP source -> signed snapshot/journal -> report -> escaped Blade table. No new ERD relationship.

Files: ClosingReport.php (source-bound diagnostic collector); closing/index.blade.php (P&L-only include); new closing/pnl-journal-references.blade.php (Green Premium scroll table); ClosingPnlActivityTest.php (deduplication, current/previous period, source isolation, zero/known-type handling, unchanged N/A and HTML escaping). Local helpers: scripts/closing-pnl-journal-references.php, scripts/closing-pnl-journal-browser.py, scripts/closing-pnl-journal-delivery.py, scripts/closing-pnl-journal-seal.php. Exact edits to shared files in owned.patch; preimages retained. No migration or change to financial arithmetic, mapping, source sync, approvals or SAP.

Tests: {totals['tests']} cases / {totals['assertions']} assertions passed in unit.xml and feature.xml. Focused impact includes P&L calculation, shared journal exclusions, report cache identity, native rendering, existing company/source/route authorization and all-company defaults. Eight Chrome component-replay checks passed at1440x900 and390x900, with both captures visually inspected. Desktop retains all columns; mobile uses contained horizontal/vertical scroll without page overflow. These are actual authorized retained-data Blade replays, not authenticated application HTTP UAT or a timing SLA.

Retained November2026 verification:44 source-bound journals, SMA16, PMI18, MAP10. Examples PMI364141 dated31Oct2026 and368126 dated30Nov2026. SMA Testing lacks full period coverage and supplies no invented references. The list is evidence of missing original-type metadata, not a conclusion that all listed entries are closing entries or incorrect. Official P&L remains N/A pending that evidence. Actual metadata recorded in actual.json, sanitized component in actual.html, screenshots journal-references-1440.png and journal-references-390.png. Zero SAP HTTP requests and zero financial writes in verification.

Manual: open Closing -> Profit & Loss, choose company/source/month and apply. Under the KPI area, read Jurnal penyebab P&L belum lengkap. Copy No. jurnal SAP (JdtNum), switch to the displayed CompanyDB in SAP, and search Journal Entry by Trans. No. Compare posting date; entries labeled Bulan pembanding belong to the previous month. Scroll the table for every reference. The list is automatic for all authorized current/future sources, using their own retained data. No button grants approval or changes evidence.

Rollback owned collector/include/test hunks and remove the new partial only after removing its include. Keep audit/source history and unrelated dirty-worktree edits. No phase promotion, Finance UAT or approval implied. Existing read audits cover access; completion.json is an authenticated engineering delivery receipt only.
'''
for name in ('docs/reviews/CLOSING_PNL_JOURNAL_REFERENCES_20261223.md', 'docs/guides/CLOSING.md', 'docs/HANDOVER_LOG.md'):
    p = root / name
    if marker.encode() not in p.read_bytes():
        with p.open('ab') as f:
            f.write((note if 'reviews/' in name else f'\n\n## {marker}\n\nClosing P&L now directly lists source JdtNum, company/CompanyDB/environment, posting date and current/previous period for unproven journal types. Source/journal deduplication and existing scope/read audits retained; N/A and closing exclusions unchanged. {totals["tests"]} focused tests/{totals["assertions"]} assertions and8 Chrome component-replay checks passed; no authenticated HTTP UAT claim. Actual November:44 journals (SMA16/PMI18/MAP10). No SAP request/write, migration, financial approval or phase change. Manual, owned files, unchanged relationships and rollback: docs/reviews/CLOSING_PNL_JOURNAL_REFERENCES_20261223.md. Evidence: docs/evidence/closing/2026-12-23/pnl-journal-reference-01/.\n').encode())
files = list(owned.values()) + [
    'faros-app/resources/views/closing/pnl-journal-references.blade.php',
    'docs/reviews/CLOSING_PNL_JOURNAL_REFERENCES_20261223.md',
    'scripts/closing-pnl-journal-references.php', 'scripts/closing-pnl-journal-browser.py',
    'scripts/closing-pnl-journal-delivery.py', 'scripts/closing-pnl-journal-seal.php',
]
files += [p.relative_to(root).as_posix() for p in out.rglob('*') if p.is_file() and p.name not in ('manifest.json','completion.json')]
(out / 'manifest.json').write_text(json.dumps({'task':marker,'files':{name:hashlib.sha256((root/name).read_bytes()).hexdigest() for name in sorted(set(files))}},indent=2)+'\n')
print(json.dumps(summary))
