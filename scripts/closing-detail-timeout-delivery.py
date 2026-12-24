"""Produce owned Closing drawer engineering handover after actual observations finish."""
from pathlib import Path
import datetime, difflib, hashlib, json, subprocess
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/closing/2026-12-22/detail-01'
read=lambda n:json.loads((OUT/n).read_text(encoding='utf8'))
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not (OUT/'delivery-manifest.json').exists()
actual,verification,browser,capture=map(read,['actual.json','verification.json','browser-final.json','browser-capture-final.json'])
assert actual['authenticated'] and all(t['status']=='READY' for t in actual['tasks'])
assert all(c['passed'] for b in [browser,capture] for c in b['checks'])
checks={c['name']:c for b in [browser,capture] for c in b['checks']}
summaries=[]
for t in actual['tasks']:
    if t['kind']!='detail' or 'variant' in t:continue
    assert t['report_total_matches'] and t['filtered_matches_report']
    report=next(x for x in actual['tasks'] if x['source_id']==t['source_id'] and x['kind']=='report')
    search=next(x for x in actual['tasks'] if x['source_id']==t['source_id'] and x.get('variant')=='empty-search')
    journal=next(x for x in actual['tasks'] if x['source_id']==t['source_id'] and x['kind']=='journal')
    assert report['result']['cfReady'] and report['result']['cashReconciled']
    assert search['report_total_matches'] and search['empty_search_verified'] and journal['result']['read_only']
    pages=[x for x in actual['tasks'] if x['source_id']==t['source_id'] and x.get('variant')=='page2']
    assert all(x['report_total_matches'] and x['page2_verified'] for x in pages)
    summaries.append({'company':t['company'],'source_id':t['source_id'],'period':'2026-11','target':t['filter']['target'],'count':t['result']['count'],'report_total':t['result']['report_total'],'filtered_total':t['result']['filtered_total'],'search_empty_verified':True,'page2_checked':bool(pages),'journal':journal['result']})
assert any(x['target']=='item:3:109:out' and x['report_total']=='-93750000.0000' for x in summaries)
before,after=read('pmi-global-before.json'),read('pmi-global-after.json')
out={'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'status':'CLOSING_DETAIL_TIMEOUT_RECOVERED_AVAILABLE_SOURCES_CHECKED','before_seconds':before['elapsed_seconds'],'after_seconds':after['elapsed_seconds'],'timing_basis':'Actual actor-authorized controller calls with local query profiling, HTTP transport excluded; no SLA','companies':summaries,'missing':actual['missing'],'backend_unique_tests':verification['backend_unique_tests'],'assertions':verification['assertions'],'browser_unique_checks':len(checks),'official_sap_report_matched':False,'financial_approval':False}
(OUT/'result-summary.json').write_text(json.dumps(out,indent=2)+'\n')
review=ROOT/'docs/reviews/CLOSING_DETAIL_TIMEOUT_20261222.md'
assert '## Diagnosis and final change' not in review.read_text()
body='''
## Diagnosis and final change

The reported message was reproduced exactly with the preimage native Closing module: one 15-second GET timer aborted the drawer's parent controller, stopping all subsequent polling. Actual PMI item109:out controller calls in both global and SAP-source contexts each took17.423seconds to return a valid202. A later isolated profile took15.561seconds. The client deadline was shorter than these valid responses. The request had318queries; two overlapping all/relevant snapshot-row aggregates and the generation count dominated database time.

ClosingDisplay now derives exact all-source rows and relevant-period count/MAX from one parent-bound grouped query. Read-only same-transaction benchmarks show identical all/relevant counts and last IDs for every available source: SMA564448rows, PMI903716, MAP207836. Grouped aggregate times3.587/4.734/0.711seconds versus old double scans5.897/8.452/2.203seconds. These are local observations, not SLAs. Actual PMI post-change controller response was9.808seconds/202; another later observation11.898seconds/202 is retained under a misleading early label pmi-global-ready.json and must not be interpreted as200. Other source publication/worker changes can legitimately supersede the display. Final actor-authorized controller observation returned200 in10.640seconds with one actual row and report/filtered/page totals all-93750000.0000 (pmi-controller-confirmed.json).

The drawer retains a parent cancellation controller for item changes/close and uses a new request-local controller with25-second GET timeout. Timeout/network/502/503/504 can retry at most three consecutive failures; successful202 resets that count. Auth/session/context/worker/malformed responses stop with explicit guidance. Pending detail/journal responses expose advisory source progress without amounts. Ten-minute default/idle and thirty-minute advancing-progress observation remain bounded. Search/item replacement also aborts old journal work and clears stale detail state. HTTP page and journal_source filters are normalized to integers after validation, preserving semantic cache types. No POST retry, financial formula, role grant, CSS/layout, source configuration, worker/resource ceiling or migration change.

## All-company actual checks

Every active master company was enumerated. All available Production sources were checked through authorized Closing service/managed-worker reads, with SAP HTTP fenced for the observer. Table values are exact source-backed FAROS item totals, not official SAP comparison.

| Company | Source | November CF item | Transactions | Detail/report total IDR | Search / original journal |
| --- | ---: | --- | ---: | ---: | --- |
'''
for s in summaries:body+=f"| {s['company']} | {s['source_id']} | {s['target']} | {s['count']} | {s['report_total']} | Verified / {s['journal']['rows']} read-only rows |\n"
for m in actual['missing']:body+=f"| {m['company']} | unavailable | {m['code']} | N/A | N/A | User-deferred source |\n"
body+=f'''
For each available source, unfiltered report_total equals filtered_total and the actual report item. Empty search preserves report_total and returns zero rows/filtered amount. Actual page2 is recorded only where the selected item has more than one page; other pagination behavior remains covered by backend tests. Original journal drawers retain source/permission and selected-period checks. Auxiliary variant task records carry their initial baseline flags; verification of each variant uses its own report_total_matches plus empty_search_verified/page2_verified and recorded totals, not a copied baseline filtered flag.

Actual observer elapsed {actual['elapsed_seconds']}seconds includes shared-worker queueing, expired advisory source markers, code-version supersession and source updates. It is not a per-request benchmark. The correction does not promise instant cold-history preparation. PTI remains SOURCE_MISSING as explicitly deferred. P&L Finance categories/journal semantics, CF Unallocated, MAP cash definition and independent official SAP comparison remain unchanged/open. No invented mapping, export request, official MATCHED, financial approval, business UAT or phase advance.

A final runtime read found an additional preexisting automatic-sync cutoff: PMI CLOSING_SYNC_CURSOR_INVALID. Narrow existing Service Layer GET triage returned five arrivals after cursor369603; journal369608 is dated23December2026, later than the22December server date. Existing future-date validation blocks this incremental batch; no cursor or SAP data was changed. November source/detail proof remains available. Preserve the cutoff negative: a future-date handling policy requires separate scoped review, and the existing scheduler can retry once that date is current. Evidence cursor-triage.json records identifiers/dates only.

## Focused verification and ownership

{verification['backend_unique_tests']} unique backend cases / {verification['assertions']} assertions passed after deduplicating the final focused and canonical-filter runs. Closing feature, ClosingDisplay cache/version negatives and directly related GlobalSource guards cover report/detail/COA series, permissions, tampering, future/relevant publications, parent namespace and storage transitions. The GlobalSource class includes its existing cross-menu context reads; no broad independent application sweep was run. PHP syntax checks passed. Native Chrome parsed/executed the changed module.

{len(checks)} unique successful native browser checks use actual sanitized Blade/native premium-control-Closing bootstrap, accelerated timing/status fixtures and replay of actual private source bodies. Before reproduction is separate. Slow valid response, retry after timeout/network, failed/denied/malformed, bounded/idle progress, stale-item cancellation, close, three-source detail/journal and desktop/mobile overflow were checked. Browser timing/GET replies are fixtures, not authenticated HTTP login or Finance UAT. The initial harness CDP diagnostic NameError was corrected and retained. A later harness finished every transport assertion, then its15minute data-waiter expired before all source observations completed. Those recorded successful transport assertions are combined transparently with the later actual-capture phase in browser-final.json; no uninterrupted full-run claim or product failure is inferred from the infrastructure wait. No unexecuted assertion is counted. A subsequent capture navigation race and a desktop-to-mobile resize capture were corrected in the harness by unique navigation URLs/title readiness and fresh native startup at each viewport; failed attempts remain. Final screenshots regenerate the DOM with partner/reference/description and bank-account captions masked; original amounts and source context remain.

HTTP8871 login200, anonymousClosing302 and changed JS200 byte-equal to disk.41 existing migrations Ran, no schema/ERD relationship change. Prior18/21December and22December all-company sealed evidence entries/manifests remain unchanged; runtime/manual changes are intentional owned deltas. No original source/audit/queue purge, forced worker stop or resource increase. Existing native184 reconciliation backlog is preserved.

Owned runtime hunks: ClosingDisplay exact metadata aggregation; ClosingController integer filter normalization and pending progress; closing.js isolated request cancellation/retry/stale state. Tests: ClosingReportTest three added contracts. Manual/architecture: marked Closing guide and reports dictionary append. ClosingDetail preimage was protected and left unchanged. New helper/evidence/review files are enumerated by manifest. Rollback uses owned reverse patch and new-file list only, preserving all prior dirty work and source histories; shared mixed-encoding handover is appended as bytes with its old prefix verified.

Evidence: [summary](../evidence/closing/2026-12-22/detail-01/result-summary.json), [actual source/item checks](../evidence/closing/2026-12-22/detail-01/actual.json), [query count parity](../evidence/closing/2026-12-22/detail-01/metadata-count-benchmark.json), [backend/HTTP/seal checks](../evidence/closing/2026-12-22/detail-01/verification.json), [native browser](../evidence/closing/2026-12-22/detail-01/browser-final.json), masked screenshots pmi-detail-1440.png / pmi-detail-390.png, signed completion.json. Private source rows remain outside public artifacts, bound by private file hashes in the engineering manifest.
'''
with review.open('a',encoding='utf8') as f:f.write(body)
prefix=read('handover-prefix.json');h=ROOT/'docs/HANDOVER_LOG.md';raw=h.read_bytes();assert hashlib.sha256(raw[:prefix['length']]).hexdigest()==prefix['sha256']
marker='CLOSING_DETAIL_TIMEOUT_20261222';assert marker.encode() not in raw
append=f'''
<!-- {marker} -->
22 December2026: user-reported Cash Flow item detail15second AbortError reproduced exactly; actual PMI109:out valid202 took17.423s. ClosingDisplay grouped exact parent row counts once instead of duplicate full history scans; three-source count/MAX parity verified. PMI post-change response9.808s/202, later11.898s/202 retained, no SLA. Request-local25second timeout + max3 consecutive transient GET retries no longer aborts drawer lifetime; parent cancel still fences switched/closed detail and journals. Explicit failed/context/auth messages, advisory progress bounds, integer HTTP page/journal_source normalization. No financial formula/UI CSS/SAP business/config/permission/schema/resource ceiling change.

Actual available sources SMA/PMI/MAP item detail/search and original journals verified; reported PMI item1row/-93750000.0000. PTI remains user-deferred missing source. Backend{verification['backend_unique_tests']}/{verification['assertions']} and native browser{len(checks)} unique checks pass, controlled timing/status + actual private-body replay, no authenticated browser/live HTTP SLA/Finance UAT claim.41migrations unchanged. Prior sealed18/21/22December evidence preserved, all source/audit/queue histories retained, no forced worker/purge. Existing P&L/Unallocated/MAP cash-definition/officialSAP comparison remain open. New observed PMI scheduler cutoff blocks arrival369608 dated23December beyond22December today, cursor369603 unchanged; triage uses existing GET only. November source data stays available; no future-date guard bypass. Actual observer elapsed includes shared queue and advisory-marker rebuild, not normal warm-request time.

Review/manual/dictionary: docs/reviews/CLOSING_DETAIL_TIMEOUT_20261222.md, docs/guides/CLOSING.md, docs/architecture/CLOSING_REPORTS.md. Evidence/owned reverse patch/preimages/private hashes/signed completion: docs/evidence/closing/2026-12-22/detail-01. Actual audit {actual['audit_id']} authenticated. Reverse owned hunks/new files only, preserve mixed-encoding handover prefix and later appends. No phase or canonical business UAT revision change.
<!-- /{marker} -->
'''
with h.open('ab') as f:f.write(append.encode())
(OUT/'handover-append.txt').write_bytes(append.encode())
pre=read('preimages.json');patch=''
for path,digest in pre.items():
    original=OUT/'preimages'/path;assert sha(original)==digest
    patch+=''.join(difflib.unified_diff(original.read_text(encoding='utf8').splitlines(True),(ROOT/path).read_text(encoding='utf8').splitlines(True),fromfile='a/'+path,tofile='b/'+path))
(OUT/'owned.patch').write_text(patch,encoding='utf8',newline='')
result=subprocess.run(['git','apply','--reverse','--check','--whitespace=nowarn',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True);assert result.returncode==0,result.stderr
(OUT/'rollback-check.json').write_text(json.dumps({'reverse_owned_patch_check':True,'rollback_executed':False,'handover_prefix_preserved':hashlib.sha256(h.read_bytes()[:prefix['length']]).hexdigest()==prefix['sha256']},indent=2)+'\n')
new=['docs/reviews/CLOSING_DETAIL_TIMEOUT_20261222.md']+[p.relative_to(ROOT).as_posix() for p in (ROOT/'scripts').glob('closing-detail-timeout-*') if p.is_file()]
files=set(pre)|set(new)|{p.relative_to(ROOT).as_posix() for p in OUT.rglob('*') if p.is_file()}
private={p:sha(ROOT/'faros-app/storage/app/private'/p) for p in actual['private_detail_bodies'].values()}
manifest={'status':out['status'],'validation':{'backend_unique_tests':out['backend_unique_tests'],'assertions':out['assertions'],'browser_unique_checks':len(checks)},'schema_change':False,'sap_business_or_configuration_writes':0,'official_sap_report_matched':False,'financial_approval':False,'owned_preimages':pre,'owned_new_files':new,'handover_append_marker':marker,'private_artifacts_sha256':private,'files':{p:sha(ROOT/p) for p in sorted(files)}}
(OUT/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n');print(json.dumps({'files':len(files),'private_files':len(private),'manifest_sha256':sha(OUT/'delivery-manifest.json')}))
