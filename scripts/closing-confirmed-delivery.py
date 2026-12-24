"""Record the exact confirmed-journal delivery without resetting shared files."""
from pathlib import Path
import difflib, hashlib, json
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
out = root / 'docs/evidence/closing/2026-12-23/confirmed-closing-01'
marker = 'CLOSING_CONFIRMED_JOURNALS_20261223'
owned = {
    'ClosingDefinition.php': 'faros-app/app/Services/Closing/ClosingDefinition.php',
    'ClosingSource.php': 'faros-app/app/Services/Closing/ClosingSource.php',
    'ClosingDisplay.php': 'faros-app/app/Services/Closing/ClosingDisplay.php',
    'ClosingReport.php': 'faros-app/app/Services/Closing/ClosingReport.php',
    'pnl-activity.blade.php': 'faros-app/resources/views/closing/pnl-activity.blade.php',
    'index.blade.php': 'faros-app/resources/views/closing/index.blade.php',
    'closing.php': 'faros-app/config/closing.php',
    'ClosingReportTest.php': 'faros-app/tests/Feature/ClosingReportTest.php',
}
patch = ''
for before, after in owned.items():
    patch += ''.join(difflib.unified_diff((out / 'preimages' / before).read_text().splitlines(True), (root / after).read_text().splitlines(True), fromfile='a/'+after, tofile='b/'+after))
(out / 'owned.patch').write_text(patch)
totals = {'tests': 0, 'assertions': 0}
for name in ('unit-final.xml', 'feature-final.xml'):
    suite = ET.parse(out / name).getroot().find('testsuite')
    assert all(int(suite.attrib[k]) == 0 for k in ('errors', 'failures', 'skipped'))
    for key in totals:
        totals[key] += int(suite.attrib[key])
actual = json.loads((out / 'actual.json').read_text())
assert len(actual['sources']) == 3 and actual['group_totals_equal_company_sum']
assert all(s['pl_ready'] and s['raw_activity_unchanged'] and not s['remaining_pl_issues'] and s['display_status']=='READY' for s in actual['sources'])
browser = json.loads((out / 'browser.json').read_text())
assert browser['passed'] == len(browser['checks']) == 15
summary = dict(**totals, browser_replay_checks=15, authenticated_http=False, confirmed_journals=44, sources=3,
               financial_approval=False, official_sap_report_matched=False, schema_changes=0, sap_writes=0)
(out / 'verification-summary.json').write_text(json.dumps(summary, indent=2)+'\n')
(out / 'observer-initial.json').write_text(json.dumps({
    'status': 'OBSERVER_CONTEXT_ERROR_CORRECTED',
    'observed': 'SMA controller READY, then next source lookup rejected under still-active SMA request scope.',
    'correction': 'End each isolated observer controller request scope before authorizing the next company; application source guards unchanged.',
    'counted_as_pass': False,
}, indent=2)+'\n')
note = f'''

## Completed — {marker}

User confirms all previously displayed N/A-causing journals are closing entries. Applied signed exact-journal local confirmations for44 entries only: SMA/source2/Production16, PMI/source3/Production18, MAP/source4/Production10, October/November2026. All source versions4 at confirmation. Dynamic runtime has no hardcoded company list. New/future unproven journals remain blocked; no wildcard exclusion or inference from month-end/date/memo. Confirmation is local FAROS accounting classification, not a SAP OriginalJournal update, statement approval, Finance report approval or official SAP report comparison.

Each rule binds source/company/version/environment/CompanyDB, JdtNum, posting date, authenticated full retained journal payload hash and user reference USER_ALL_DISPLAYED_NA_JOURNALS_ARE_CLOSING_20261223. Existing immutable signed AuditEvent authenticates the rule checksum. Missing/tampered/stale identity, changed journal payload/date or explicit conflicting native nonclosing type fails closed. Current source data was reread before applying; the original displayed44 IDs/dates matched exactly, with no new journals silently added. Private .env received only FAROS_CLOSING_CONFIRMED_JOURNALS; other settings/credentials preserved. Per-source signed application audit IDs and setting hash are in configured.json.

Reuse/architecture: Company -> SAP source -> authenticated immutable journal snapshot -> full journal hash -> signed local classification -> shared ClosingDefinition.includePnlLine -> both P&L report and drill-down. Raw journal type and all debit/credit/net amounts remain untouched. GL Trend and cash-flow monetary paths retain raw source data. No new table, migration, route or ERD relationship. Existing report/config fingerprints invalidate prepared cache; added policy-code hash is a dependency. Hash is computed once only for listed journals in the original iterator, not via another page scan or SAP request. Existing read-access audits and exact company authorization remain active.

Owned files: new app/Services/Closing/ClosingPnlClosingPolicy.php authenticates and matches signed rules; config/closing.php reads the private setting with Testing isolation; ClosingDefinition.php loads/filter rules; ClosingSource.php exposes the bound raw hash for listed journals; ClosingDisplay.php adds policy dependency; ClosingReport.php identifies confirmed raw activity; closing/pnl-activity.blade.php labels penutup terkonfirmasi and bounds account-table scrolling; closing/index.blade.php retains requested account references after P&L becomes ready. Existing separate unknown-journal table remains for genuinely unconfirmed future entries. Tests: new Unit/ClosingPnlClosingPolicyTest.php and focused Feature/ClosingReportTest.php additions/update. Helper scripts: closing-confirmed-journals.php (--prepare/--apply), closing-confirmed-verify.php, closing-confirmed-browser.py, closing-confirmed-delivery.py and closing-confirmed-seal.php. Paths under faros-app unless stated as scripts. Exact existing-file hunks are owned.patch, with preimages retained. No unrelated dirty-worktree changes reverted.

Automated evidence: {totals['tests']} focused cases/{totals['assertions']} assertions PASS in unit-final.xml and feature-final.xml. Initial subsets31/149 and5/71 also passed but are not added again. Coverage: exact confirmed exclusions, unchanged raw type/movements, current/previous accounts, explicit native-type conflict, new unknown still blocking, source/company/date/hash changes, unsigned/tampered/stale rule rejection, report/detail exact totals, scope/permission negatives, existing native closing exclusion, Trend, CF and cache behavior. Fifteen native Chrome static replay checks PASS with full actual authorized PMI controller HTML at1440/390; desktop KPI and mobile account captures visually inspected. This is not authenticated HTTP/browser business UAT or a page-latency SLA. Screenshots: confirmed-pnl-1440.png, confirmed-pnl-390.png, confirmed-accounts-1440.png, confirmed-accounts-390.png.

Actual November results: all three configured Production controllers READY, no remaining P&L issues; SMA78, PMI84 and MAP26 raw activity accounts retain exact prior debit, credit, movement and line counts. Group P&L metrics equal the three company sums. Reported net: SMA61748548.4700, PMI243516313.4100, MAP-499131178.1100 IDR. MAP revenue is0, so its three percentage margins correctly remain null/N/A (division by zero), not because journal evidence is still missing. No negative amount is removed. Details and raw account references remain traceable. Source gaps such as PTI without a source or SMA Testing without period coverage are unaffected and never fabricated as zero.

Verification used actual existing bounded PrepareClosingPublication and WarmClosingDisplay handlers, then actual controller rendering per exact source; no new pool/worker/buffer limit, global cache purge or SAP sync was run. Successful per-source combined observer durations10.832/22.499/5.538seconds include preparation/read/render, not warm HTTP latency. Peak observer PHP90MiB. An initial observer correctly hit source isolation after retaining the SMA request context across iterations; the harness now ends each isolated context, preserving the application guard. Initial failure is not a pass. No source was missing/deleted and no application scope guard was bypassed.

Manual: Closing -> Profit & Loss -> choose November2026, matching Production company/source -> Terapkan. Revenue/profit nominal now available for SMA/PMI/MAP. In Rincian akun P&L dari jurnal SAP, confirmed references remain shown with (penutup terkonfirmasi). This table is raw pre-exclusion activity; compare with P&L statement, whose amounts exclude these entries. Copy JdtNum into SAP Journal Entry for traceability. User confirmation and native source type are separate. For a newly missing journal type, verify and record another exact audited confirmation or obtain the native type; never reuse a blanket exclusion. If source identity/payload changes, revalidate the binding before reuse.

Rollback: disable only FAROS_CLOSING_CONFIRMED_JOURNALS using an audited configuration action and reverse owned hunks/new policy as needed, preserving prior source/approval/audit evidence and unrelated edits. This restores missing-type blocking rather than replacing N/A with zero. No phase promotion, financial approval, UAT status change or SAP business/configuration write. completion.json seals engineering evidence only.
'''
for name in ('docs/reviews/CLOSING_CONFIRMED_JOURNALS_20261223.md', 'docs/guides/CLOSING.md', 'docs/HANDOVER_LOG.md'):
    p = root / name
    if marker.encode() not in p.read_bytes():
        message = note if 'reviews/' in name else f'''

## {marker}

User-confirmed44 exact previously displayed closing journals now excluded from P&L (SMA16/PMI18/MAP10), with signed source/company/version/environment/CompanyDB/JdtNum/date/full-payload hash bindings. No wildcard unknown-type rule; future unconfirmed/changed/conflicting entries still block. SAP OriginalJournal and all raw activity unchanged. Rincian akun retains journal references and labels penutup terkonfirmasi even after READY. Actual November controllers: all3 READY, zero P&L issues;78/84/26 raw activity accounts unchanged, group sums match. MAP margin remains N/A because revenue0; profit/loss nominal is available. Missing source/period states remain missing.

{totals['tests']} tests/{totals['assertions']} assertions and15 native Chrome replay checks PASS; not authenticated HTTP/Finance UAT or official SAP report matching. No schema, resource ceiling, financial approval, SAP write, UAT or phase change. Initial observer source-context error corrected in harness without weakening scope guards. Manual, files/relationships/limits/rollback: docs/reviews/CLOSING_CONFIRMED_JOURNALS_20261223.md. Evidence/audits/screenshots: docs/evidence/closing/2026-12-23/confirmed-closing-01/.
'''
        with p.open('ab') as f:
            f.write(message.encode())
files = list(owned.values()) + [
    'faros-app/app/Services/Closing/ClosingPnlClosingPolicy.php', 'faros-app/tests/Unit/ClosingPnlClosingPolicyTest.php',
    'docs/reviews/CLOSING_CONFIRMED_JOURNALS_20261223.md',
    'scripts/closing-confirmed-journals.php', 'scripts/closing-confirmed-verify.php', 'scripts/closing-confirmed-browser.py',
    'scripts/closing-confirmed-delivery.py', 'scripts/closing-confirmed-seal.php',
]
files += [p.relative_to(root).as_posix() for p in out.rglob('*') if p.is_file() and p.name not in ('manifest.json', 'completion.json')]
(out / 'manifest.json').write_text(json.dumps({'task':marker, 'files':{name:hashlib.sha256((root/name).read_bytes()).hexdigest() for name in sorted(set(files))}}, indent=2)+'\n')
print(json.dumps(summary))
