"""Seal-ready engineering report; refuses incomplete/failed final observations."""
from pathlib import Path
import ast, datetime, difflib, hashlib, json, re, subprocess, xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-23/detail-fast-01'
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
read = lambda f: json.loads((OUT / f).read_text())
assert not (OUT / 'delivery-manifest.json').exists()
actual, browser, scope = read('actual.json'), read('browser-complete.json'), read('browser-scope-final.json')
assert actual['authenticated'] and all(t['status'] == 'READY' for t in actual['tasks'])
assert all(c['passed'] for b in [browser, scope] for c in b['checks'])
lock, audit = read('actor-lock-http.json'), read('final-read-audit.json')
assert lock['passed'] and lock['actor_lock_still_held_when_response_arrived']
assert not audit['missing_requests'] and all(c['authenticated'] for c in audit['authenticated_events'])

result_files = ['regression-final.xml', 'shared-storage-final.xml', 'controller-final.xml', 'read-audit-corrected.xml', 'audit-negatives-final.xml', 'currency-audit-final.xml']
cases = {}
for f in result_files:
    for c in ET.parse(OUT / f).getroot().findall('.//testcase'):
        cases[(c.attrib.get('classname'), c.attrib['name'])] = (c, f)
assert all(c.find('failure') is None and c.find('error') is None for c, _ in cases.values())
verification = {'backend_unique_tests': len(cases), 'assertions': sum(int(c.attrib.get('assertions', 0)) for c, _ in cases.values()), 'all_passed': True,
    'latest_result_files': result_files, 'provenance': [{'class': k[0], 'name': k[1], 'latest': f} for k, (c, f) in sorted(cases.items())]}
(OUT / 'verification-final.json').write_text(json.dumps(verification, indent=2))
checks = {c['name']: c for b in [browser, scope] for c in b['checks']}
companies = []
for t in actual['tasks']:
    if t['kind'] != 'detail' or 'variant' in t: continue
    assert t['report_total_matches'] and t['filtered_matches_report']
    timings = [x['elapsed_to_render_seconds'] for x in browser['timings'] if x['company'] == t['company']]
    companies.append({'company': t['company'], 'source_id': t['source_id'], 'period': t['input']['end_month'], 'target': t['filter']['target'],
        'count': t['result']['count'], 'report_total': t['result']['report_total'], 'max_item_search_page_journal_seconds': max(timings)})
summary = {'at': datetime.datetime.now(datetime.timezone.utc).isoformat(), 'status': 'CLOSING_PREPARED_DETAIL_FIVE_SECOND_TARGET_VERIFIED',
    'basis': 'Actual native authenticated loopback HTTP, click until contents rendered; no mocked replies/timers. Prepared unchanged report context, not initial source synchronization or arbitrary host/network SLA.',
    'companies': companies, 'missing': actual['missing'], 'max_all_native_detail_seconds': max(t['elapsed_to_render_seconds'] for b in [browser, scope] for t in b['timings']),
    'combined_scope_timings': [t for t in scope['timings'] if t['company'] == 'AVAILABLE_COMBINED'], 'controlled_actor_lock_seconds': lock['elapsed_seconds'],
    'backend_unique_tests': verification['backend_unique_tests'], 'assertions': verification['assertions'], 'browser_unique_checks': len(checks),
    'schema_migrations_ran': 42, 'sap_business_or_configuration_writes': 0, 'official_sap_report_matched': False, 'financial_approval': False}
(OUT / 'result-summary.json').write_text(json.dumps(summary, indent=2))

review = ROOT / 'docs/reviews/CLOSING_DETAIL_FAST_20261223.md'
table = '\n'.join(f"| {c['company']} | {c['source_id']} | {c['count']} | {c['report_total']} | {c['max_item_search_page_journal_seconds']:.3f}s |" for c in companies)
body = f'''# Closing transaction detail latency — 23 December 2026

{(OUT / 'scope.md').read_text()}

## Result and actual measurements

The final native Chrome run uses real authenticated Laravel HTTP at8871 and the original Green Premium Blade/Closing module. No response replay, accelerated timer or synthetic amount is used. Timings start before the click and finish when the returned transaction table is rendered. Source preparation is separate. Every final measured item/search/page/journal and global/SAP-context group read is HTTP200 within5seconds; maximum across final observations {summary['max_all_native_detail_seconds']:.3f}seconds. The three individual company maxima below include search, paging where available and original journal.

| Company | Source | Item rows | Exact item/report IDR | Maximum native render |
| --- | ---: | ---: | ---: | ---: |
{table}

SMA and MAP samples are explicitly Unallocated/missing counterpart mapping; PMI is the reported native item109:out. Additional mapped operating-group checks cover every available company, explicit available-company consolidation and each SAP global context. The combined group equals the exact sum of individual groups, without intercompany elimination. PTI remains SOURCE_MISSING/user-deferred. These are source-backed FAROS arithmetic checks, not an independent official SAP report match.

## What changed and why

The earlier authorized controller result was10.640seconds/200. Repeated all-history snapshot/generation scans dominated every cache read. A parent-bound append-only local generation log now uses indexed COUNT/MAX of relevant publication events and source storage mutations. COUNT also catches lower-ID late commits. All relevant inserts, malformed child namespaces, storage transitions, source/rights/config/code changes and the original installed immutable schema contract remain fenced. Future-period inserts remain isolated; uninstalled schemas retain exact fallback scans. Original full signed source verification still precedes report/projection publication.

An encrypted chunked monthly Cash Flow movement/journal projection is built with the canonical verified report and published after a final version check. All items/groups/searches/pages share it instead of rebuilding history for every filter. Existing ClosingDetail exact report/filter/page sums remain canonical. Original journal chunks include noncash counterparts. Chunks/manifest/version are authenticated and bounded; missing/corrupt/stale data never supplies cached amounts. Projection4hour retention always requires a fresh dependency/permission check; aggregate display remains15minutes. Historical balance detail/P&L/Trend and oversized projections retain canonical preparation. Composite run metadata is loaded once, and facts memo exists only inside the short consistent metadata read, invalidated by writes/transaction/connection/source identity. Explicit detail/journal currency no longer rebuilds an unused UI currency catalog; the authoritative reader still validates currency before any amount. Wrong-currency negatives pass.

A later native retest exposed actor lock contention: SMA journal11.898seconds, database10.503seconds, while SAP publication held the same actor row. Successful read audit append waited for that lock. Closing now commits an encrypted durable read receipt to the existing database queue before returning a successful read; the existing worker appends it to the unchanged signed audit chain. Original request/actor/time and sanitized metadata are retained, replay is idempotent, retries bounded, failures retained. Financial mutations and denial audits remain synchronous. A controlled local SELECT lock changed no row: actual detail returned in{lock['elapsed_seconds']:.3f}seconds while the actor lock was still held. All{audit['expected_requests']} final expected read audits were authenticated, including that blocked-actor case. No after-response best-effort audit, missing logging or new worker pool is used.

## Verification, initial failures and limits

{verification['backend_unique_tests']} unique backend cases / {verification['assertions']} assertions pass using latest-result provenance; {len(checks)} unique final native browser checks pass. Coverage includes Closing reports/tabs/detail/currency/permission/global scope, exact totals, source tampering, generation/storage transitions, queue encryption/replay and directly affected native SAP publication/Dashboard storage guards. Full unrelated modules/UAT were not swept. Final desktop/mobile screenshots are masked and visually reviewed; no owned CSS/JS/view change. Local/testing migrations move41 to42; only the new local read-generation table/five triggers are added, with no backfill or SAP DDL. Populated guards cannot be dropped by down migration.

Failed observations are preserved: initial MAP search5.758seconds during overlapping tests; subsequent SMA journal11.898seconds led to the actor-audit fix; a later combined search5.401seconds included2.003seconds in browser network scheduling before DNS/request, with3.083seconds measured in the application. The final explicit-currency catalog optimisation and final rerun follow those observations. Initial fixture strict object identity/mock expectations and outdated no-jobs assertions were corrected to preserve no-financial-preparation guarantees while expecting durable audit receipts; original failures remain. There is no claim of an absolute five-second bound under arbitrary traffic/OS/network load or during first/full source verification. Actual initial all-company observer took{actual['elapsed_seconds']:.3f}seconds including expired source hints, code-version changes and shared-worker queueing. Never call a fast202 a loaded detail.

Source namespaces retain their original values. Initial inventory false comparison was solely raw integer1 versus Eloquent true; normalized evidence is retained separately. One cooperative reload helper reported WAITING after another existing ensure had already consumed its flag and restarted the worker; actual inventory proves running/no stop flag, with no forced worker kill. An owned observer alone was restarted to refresh code, with its partial observations retained. Queue/source/audit history and resource ceilings remain intact.

Concurrent PMI P&L work completed during this turn. Its ClosingReport, P&L Blade/partial/unit test and sealed evidence are preserved. Its feature method and guide/handover block are excluded from our reverse patch. Full preimages are historical references, not permission to overwrite shared files. Older18/21/22December sealed evidence entries and the new PMI P&L artifacts were checked unchanged. This maintenance neither advances a phase nor grants Finance/business UAT approval.

## Manual, rollback and evidence

Open Closing > Cash Flow, choose the required available SBU/month, wait for the report to be verified, then click an item/group. Cari/page changes and Lihat Jurnal now read prepared rows. Permission/source changes invalidate them immediately; Unallocated stays transparent. See docs/guides/CLOSING.md and docs/architecture/CLOSING_REPORTS.md for operation/audit retention, and ERD_AND_DATA_DICTIONARY.md for the local log. PTI still requires the user-deferred SAP source. Existing P&L mapping, journal-type and MAP cash-definition Finance questions remain unchanged.

Rollback only owned.patch in reverse with whitespace tolerance; do not restore whole dirty preimages. Preserve all populated generation history/guards and use forward repair. Handover is appended as bytes with the previous prefix verified. Owned new files are enumerated separately. No SAP business/configuration mutation, grant change, source reset, cache/queue purge, resource increase or forced worker stop occurred.

Evidence: result-summary.json, verification-final.json, browser-complete.json, browser-scope-final.json, actor-lock-http.json, final-read-audit.json, audit-lock-diagnosis.json, prior-evidence-check.json and concurrent-pnl-work-preserved.json under docs/evidence/closing/2026-12-23/detail-fast-01/. Completion receipt authenticates the engineering manifest only.
'''
assert not review.exists(); review.write_text(body, encoding='utf8')

# Rollback bases include concurrent additions, so only our own hunks are reversed.
preimages = read('preimages.json'); patch = []; exclusions = []
foreign = json.loads((ROOT / 'docs/evidence/closing/2026-12-23/pmi-pnl-01/manifest.json').read_text())
for item in preimages:
    f = item['path']
    if f == 'docs/HANDOVER_LOG.md': continue
    old = (OUT / 'preimages' / f).read_bytes().decode('utf8').replace('\r\n', '\n')
    new = (ROOT / f).read_bytes().decode('utf8').replace('\r\n', '\n')
    if f.endswith('/ClosingReportTest.php'):
        pattern = r'(?ms)^    public function test_unmapped_pnl_keeps_authorized_account_activity_visible_without_certifying_profit\(\): void\n.*?(?=^    public function |^    private function |^    public static function |^    #\[)'
        match = re.search(pattern, new); assert match
        anchor = new[match.end():].split('\n', 1)[0]
        assert match.group(0) not in old and anchor in old
        old = old.replace(anchor, match.group(0) + anchor, 1)
        exclusions.append('foreign P&L feature method preserved')
    if f == 'docs/guides/CLOSING.md':
        raw = (ROOT / f).read_bytes(); mark = raw.index(b'<!-- /CLOSING_PMI_PNL_20261223 -->') + len(b'<!-- /CLOSING_PMI_PNL_20261223 -->')
        matches = [raw[:n] for n in range(mark, mark + 10) if hashlib.sha256(raw[:n]).hexdigest() == foreign['files'][f]]
        assert len(matches) == 1
        old = matches[0].decode('utf8').replace('\r\n', '\n'); exclusions.append('foreign P&L guide block preserved')
    base = OUT / 'rollback-bases' / f; base.parent.mkdir(parents=True, exist_ok=True); base.write_text(old, encoding='utf8', newline='\n')
    patch.extend(difflib.unified_diff(old.splitlines(True), new.splitlines(True), fromfile='a/' + f, tofile='b/' + f))
(OUT / 'owned.patch').write_text(''.join(patch), encoding='utf8', newline='\n')
check = subprocess.run(['git', 'apply', '--reverse', '--check', '--ignore-space-change', str((OUT / 'owned.patch').relative_to(ROOT))], cwd=ROOT, capture_output=True, text=True)
assert check.returncode == 0, check.stderr

handover = ROOT / 'docs/HANDOVER_LOG.md'; prefix = handover.read_bytes()
initial = (OUT / 'preimages/docs/HANDOVER_LOG.md').read_bytes(); assert prefix.startswith(initial)
base = OUT / 'rollback-bases/docs/HANDOVER_LOG.md'; base.parent.mkdir(parents=True, exist_ok=True); base.write_bytes(prefix)
note = f'''\n\n<!-- CLOSING_DETAIL_FAST_20261223 -->
23December2026 authorized Closing Cash Flow transaction detail speed repair: parent-bound append-only local generation fence replaces repeated historical row scans; encrypted prepared monthly item/group/search/page/journal projection shares verified report, with fresh source/ACL/version guards and exact canonical totals. Short transaction-only facts reuse and one run query remove duplicate metadata; explicit AJAX currency is still reader-validated. Actor-lock delay11.898s isolated to synchronous read audit during SAP publication: encrypted durable existing-queue receipt before200, replay-idempotent signed audit append on the same worker; financial/denial audits unchanged. No missing audit or afterResponse shortcut.

Actual native HTTP final all available companies: {', '.join(c['company']+' max'+str(c['max_item_search_page_journal_seconds'])+'s' for c in companies)}; maximum final combined/context observation{summary['max_all_native_detail_seconds']}s. Controlled held-actor detail{lock['elapsed_seconds']}s, record authenticated. {verification['backend_unique_tests']}unique/{verification['assertions']}assertions, {len(checks)}unique native browser checks PASS. Source prep/cold/traffic/OS latency remains distinct; initial failed5.758/11.898/5.401s observations retained. PTI missing/user-deferred; official SAP reconciliation/Finance/P&L mapping and canonical UAT not promoted. SAP remains read-only.

Local/testing42migrations (one additive FAROS generation log/five triggers, no backfill). Source identities, signed histories and prior sealed evidence preserved; no pool/memory increase, queue/cache purge or forced worker stop. Concurrent PMI P&L source/view/feature/guide/handover/evidence explicitly preserved/excluded from rollback. Roll back only owned.patch; retain populated guards/history and append-only handover prefixes. Review docs/reviews/CLOSING_DETAIL_FAST_20261223.md; evidence docs/evidence/closing/2026-12-23/detail-fast-01/. No new phase/approval gate.
<!-- /CLOSING_DETAIL_FAST_20261223 -->\n'''
with handover.open('ab') as stream: stream.write(note.encode('utf8'))
assert handover.read_bytes().startswith(prefix)
(OUT / 'ownership-verification.json').write_text(json.dumps({'reverse_patch_check': True, 'handover_prior_prefix_sha256': hashlib.sha256(prefix).hexdigest(), 'handover_prior_prefix_bytes': len(prefix),
    'handover_initial_prefix_preserved': True, 'foreign_exclusions': exclusions, 'whole_preimage_restore_forbidden': True}, indent=2))

owned = [x['path'] for x in preimages] + ['faros-app/app/Services/Closing/ClosingReadGeneration.php', 'faros-app/app/Services/Closing/ClosingCashDetailProjection.php',
    'faros-app/app/Jobs/RecordClosingReadAudit.php', 'faros-app/database/migrations/2026_12_23_000001_add_closing_snapshot_read_generations.php',
    'scripts/migrate-closing-read-generations.php', str(review.relative_to(ROOT))]
owned += [str(p.relative_to(ROOT)) for p in (ROOT / 'scripts').glob('closing-detail-fast-*') if p.is_file()]
files = set(owned) | {str(p.relative_to(ROOT)) for p in OUT.rglob('*') if p.is_file() and p.name not in ['delivery-manifest.json', 'completion.json']}
private = {str(p.relative_to(ROOT / 'faros-app/storage/app/private')): sha(p) for p in (ROOT / 'faros-app/storage/app/private/closing-detail-fast').glob('*.json')}
manifest = {'status': summary['status'], 'files': {f: sha(ROOT / f) for f in sorted(files)}, 'private_artifacts_sha256': private,
    'owned_existing_hunks_only': [x['path'] for x in preimages], 'foreign_exclusions': exclusions, 'validation': {k: summary[k] for k in ['backend_unique_tests', 'assertions', 'browser_unique_checks']},
    'schema_change': 'one local FAROS append-only generation table/five triggers; no backfill', 'sap_business_or_configuration_writes': 0,
    'financial_approval': False, 'official_sap_report_matched': False, 'authenticated_native_http_session': True, 'credential_login_form_exercised': False}
(OUT / 'delivery-manifest.json').write_text(json.dumps(manifest, indent=2))
print(json.dumps({'status': summary['status'], 'manifest_sha256': sha(OUT / 'delivery-manifest.json'), 'files': len(files), 'backend_tests': verification['backend_unique_tests'], 'browser_checks': len(checks)}))
