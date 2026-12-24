"""Build engineering delivery from recorded actual/test evidence; no application writes."""
from pathlib import Path
import csv, datetime, difflib, hashlib, json, subprocess

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-22/all-companies-01'
load = lambda n: json.loads((OUT / n).read_text(encoding='utf8'))
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
assert not (OUT / 'delivery-manifest.json').exists()
actual, fresh, detail, mapping, verify = map(load, ['actual-all-companies.json', 'fresh-reports.json', 'actual-details.json', 'metadata-mapping.json', 'verification-summary.json'])
assert all(x['status'] == 'READY' for x in actual['tasks']) and len(actual['tasks']) == 9
assert all(x['status'] == 'READY' for x in fresh['tasks'].values())
assert all(x['status'] == 'READY' for x in detail['tasks']) and all(x.get('total_matches', True) for x in detail['tasks'])
assert fresh['available_consolidation_equals_individual_sum']
assert all(x['authenticated'] for x in [actual, fresh, detail, mapping])
rows = []
for t in fresh['tasks'].values():
    if t['company'] == 'AVAILABLE_SOURCES_ONLY' or t['input']['tab'] != 'cash-flow': continue
    r = t['report']; company = t['company']
    for key, amount in [(k, r[k]) for k in ['opening', 'netCash', 'closing']] + list(r['cf'].items()):
        rows.append([company, t['company_db'], '2026-11', 'Cash Flow', key, '', amount, '', 'NEED CONFIRMATION', 'Official SAP report unavailable via exposed existing read-only Service Layer; calculated snapshot value only'])
    p = next(x for x in fresh['tasks'].values() if x['company'] == company and x['input']['tab'] == 'profit-loss')
    for key in ['group:'+k for k in p['report']['pl']] + ['metric:'+k for k in p['report']['metrics']]:
        rows.append([company, t['company_db'], '2026-11', 'Profit & Loss', key, '', '', '', 'UNMAPPED', 'Incomplete COA categories and unproven OriginalJournal; no complete subtotal/KPI certified'])
for t in actual['tasks']:
    if t['input']['tab'] != 'coa-trend': continue
    db = next(c['company_db'] for c in actual['companies'] if c['company'] == t['company'])
    for code, companies in t['report']['series'].items():
        for months in companies.values():
            for month, amount in months.items(): rows.append([t['company'], db, month, 'COA Trend', code, '', amount, '', 'NEED CONFIRMATION', 'Actual source sample only; official SAP report comparator unavailable'])
for c in actual['companies']:
    if c.get('issue'):
        for report in ['Cash Flow', 'Profit & Loss', 'COA Trend']: rows.append([c['company'], '', '2026-11', report, '', '', '', '', 'DATA NOT AVAILABLE', c['issue']+'; source setup deferred by user'])
with (OUT / 'financial-reconciliation.csv').open('w', encoding='utf-8-sig', newline='') as f:
    w = csv.writer(f); w.writerow(['Company/SBU', 'CompanyDB', 'Period', 'Report', 'Group/COA', 'SAP official value', 'FAROS value', 'Difference', 'Validation status', 'Reason']); w.writerows(rows)

summary = {'at': datetime.datetime.now(datetime.timezone.utc).isoformat(), 'companies': [], 'available_consolidation': fresh['available_sum'], 'official_sap_report_matched': False, 'financial_approval': False}
for c in actual['companies']:
    if c.get('issue'): summary['companies'].append(c); continue
    t = fresh['tasks'][str(c['source_id'])+':cash-flow']; r = t['report']
    m = next(m for m in mapping['sources'] if m.get('source_id') == c['source_id'])
    d = next(d for d in detail['tasks'] if d['source_id'] == c['source_id'] and d['kind'] == 'detail')
    j = next(d for d in detail['tasks'] if d['source_id'] == c['source_id'] and d['kind'] == 'journal')
    controller = load('source-'+str(c['source_id'])+'-controller-final.json'); assert controller['display']['status'] == 'READY' and controller['report']['cashReconciled']
    summary['companies'].append(c | {k: r[k] for k in ['opening', 'netCash', 'closing', 'cashReconciled', 'plReady']} | {'unallocated': r['cf']['unallocated'], 'coa_count': m['coa_count'], 'cash_accounts': m['cash_accounts'], 'all_master_unmapped_candidates': m['unmapped_candidates'], 'posted_current_prior_unmapped_coa': sum('belum dipetakan' in i for i in r['plIssues']), 'journal_type_unproven': any('JOURNAL_TYPE_UNPROVEN' in i for i in r['plIssues']), 'operating_detail': d['result'], 'journal': j['result'], 'cached_controller_seconds': controller['elapsed_seconds']})
(OUT / 'result-summary.json').write_text(json.dumps(summary, indent=2)+'\n', encoding='utf8')

review = ROOT / 'docs/reviews/CLOSING_ALL_COMPANIES_20261222.md'
assert '## Completed implementation' not in review.read_text(encoding='utf8')
body = '''
## Completed implementation

The reproducible failure was cold history preparation exceeding one display job, then delaying other companies. Added source-bound per-publication preparation on the existing queue, batches of up to eight originals, round-robin source ordering and a 45-second soft yield between complete originals. Reauthorization and full original evidence remain mandatory. Four-hour encrypted progress markers contain no amounts and cannot certify a report. Successful original/ledger verification renews its 24-hour derived cache; source, key, runtime, rule and code changes still invalidate work. The final report authenticates originals and rechecks its display version. No worker/resource ceiling changed.

P&L now selects only current/prior-month movement publications. COA Trend uses authenticated all-account monthly prefixes. Journal drawers validate the selected source ledger, then read the actual original containing the requested journal within the selected monthly segments. Browser progress reports prepared-original counts, retains a ten-minute idle limit, and allows up to thirty minutes only while positive counts increase. No CSS, layout, permission grant, source/Finance configuration or unrelated module was edited.

## Actual outcomes

All active master companies were enumerated dynamically. Production sources SMA/2, PMI/3 and MAP/4 are version 4 and IDR. SMA Testing source is isolated. PTI has no active Production source and remains explicitly SOURCE_MISSING, as deferred by the user. All nine actual tasks returned READY: three Cash Flow calculations, three P&L responses with incomplete financial classification, and three October-November COA trend samples. READY response is not financial approval. SMA/PMI selected trend samples are genuinely zero; MAP changes from zero in October to -73000000.0000 in November. Exact full/prefix parity and series/matrix behavior are also tested. This is sample validation, not every COA or Finance UAT.

| Company / CompanyDB | November opening (IDR) | Net cash | November closing | CF / trend | P&L |
| --- | ---: | ---: | ---: | --- | --- |
'''
for c in sorted(summary['companies'], key=lambda c: c['company']):
    if c.get('issue'): body += f"| {c['company']} / unavailable | N/A | N/A | N/A | DATA NOT AVAILABLE | DATA NOT AVAILABLE |\n"; continue
    body += f"| {c['company']} / {c['company_db']} | {c['opening']} | {c['netCash']} | {c['closing']} | Calculated / sample available | UNMAPPED |\n"
body += '''
Each available source satisfies opening + net cash + adjustment = closing, with zero adjustment. CF contains transparent Unallocated values: SMA -205177533.1400, PMI -153743249.1900, MAP -247599031.9100. Therefore cash classification is not complete even though balances calculate. Internal cash transfers remain excluded by existing proven rules. MAP negative balance retains SAP CashAccount=tYES coverage, including the native cash-flagged loan account; Finance must confirm the official cash/equivalent definition.

Explicit consolidation of only available SMA/PMI/MAP equals their individual sum: opening -6771780857.8600, net -1347959845.2400, closing -8119740703.1000. This is neither full four-company consolidation nor intercompany elimination. The all-master selection including PTI returns its missing-source reason without fabricated partial financial totals.

Operating drill-down: SMA 33 rows / 162647160.0000; PMI 24 / -88029816.0000; MAP 11 / -816057375.0000. Each report_total equals filtered_total and its report operating group. Each source's original journal drawer returned two original read-only rows. No full-history closing-balance detail reindex was unnecessarily requested. Prior sealed October-November closing-detail tests remain evidence, not a new live recheck claim.

Initial observer elapsed 1797.773 seconds across all nine tasks, including implementation-time code invalidation, competing tests/queue work and a genuine cold rebuild of 282 originals (SMA80, PMI107, MAP95). This is not an isolated report benchmark or a latency SLA. At 10:01 WIB, fresh authorized controller reads were READY in SMA4.672s, PMI6.213s and MAP2.255s under parallel checks. Future source/version changes can legitimately prepare again. Final display queue was empty; native reconciliation_batches184 backlog was preserved. Historical failed_jobs entries remain unchanged, not purged. Automatic source status DATA INCOMPLETE still reflects outstanding business completeness and is not relabelled fully verified.

## Evidence and focused tests

165 unique backend cases / 1441 assertions passed: Closing feature69/654, all Closing unit75/486, directly related GlobalSource/Bank/selected Weekly21/301. Source isolation, revoked company rights, job reauthorization, additive administration permission installation/assignment, missing source, duplicate/tampered data, cutoff, decimal balance, transfer/allocation, report/detail/COA-series, negative cache/TTL and stale versions are covered. Early failing fixture and journal-range runs are retained; the fixture mock and actual selected-segment bug were corrected and relevant suites rerun. Only final nonoverlapping suites contribute to totals.

39 native Chrome checks passed, using actual sanitized controller Blade and native repository assets: desktop1440/mobile390, amounts, overflow, versioned module mount, GlobalApply, context/network/worker errors, delayed READY, progress/idle/absolute bounds. Status/time and GlobalApply network replies are controlled fixtures. No authenticated HTTP browser login or Finance UAT is claimed. Screenshots were visually inspected. Local8871 login200, anonymousClosing302, JS200 byte-equal to disk. PHP syntax checks passed for owned PHP/helpers; native Chrome parsed/executed JavaScript. No unrelated full-suite sweep. Prior sealed18December256 and21December53 evidence entries plus manifest hashes are unchanged. Migration inventory41 Ran, latest batch37, no migration/schema modification.

Artifacts: [result summary](../evidence/closing/2026-12-22/all-companies-01/result-summary.json), [actual tasks](../evidence/closing/2026-12-22/all-companies-01/actual-all-companies.json), [fresh scopes and consolidation](../evidence/closing/2026-12-22/all-companies-01/fresh-reports.json), [detail and journals](../evidence/closing/2026-12-22/all-companies-01/actual-details.json), [metadata counts/distributions](../evidence/closing/2026-12-22/all-companies-01/metadata-mapping.json), [test/HTTP/seal verification](../evidence/closing/2026-12-22/all-companies-01/verification-summary.json), [comparison register](../evidence/closing/2026-12-22/all-companies-01/financial-reconciliation.csv).

![Actual MAP November desktop](../evidence/closing/2026-12-22/all-companies-01/map-nov-1440.png)

![Actual MAP November mobile](../evidence/closing/2026-12-22/all-companies-01/map-nov-390.png)

## Remaining business blockers and concrete actions

1. Finance must confirm remaining P&L categories in the private `faros-app/storage/app/private/closing-all-companies/finance-mapping-candidates.csv`: SMA207, PMI207, MAP122, total536 all-master candidates. Existing SAP UDF/hierarchy/native grouping evidence and recommendations accompany every candidate; none was promoted automatically. Current/prior posted nonzero unclassified COA are SMA70, PMI66 and MAP21; these differ deliberately from all-master counts. Each company also has REPORT_PNL_JOURNAL_TYPE_UNPROVEN. Finance/SAP owner must supply the existing authoritative journal-type interpretation where OriginalJournal is absent before the confirmed closing-entry exclusion can produce complete P&L KPIs. No arbitrary fallback is introduced.
2. Cash Flow Unallocated requires Finance review of missing counterpart mapping and ambiguous relations. Rules remain native U_GROUP_CASHFLOW/U_AA_GROUP_CF O/I/P, proven counterpart allocation, no pro-rata and no fabricated SAP assignment. Review MAP cash/equivalent definition separately.
3. PTI connection/CompanyDB remains for the user to process through existing Koneksi SAP & Sync. No invented or hardcoded source and no new credential request in chat.
4. Independent official SAP P&L, direct Cash Flow and GL/trial-balance-by-COA comparator is still unavailable through exposed existing Service Layer capabilities (FinancialReportTemplates not exposed; accessible SQLQueries empty). Finance/SAP owner must identify an already available read-only report endpoint/template, with CompanyDB SMA/PMI/MAP, November2026 (trendOctober-November), IDR/local currency, posting-date cutoff, SBU=CompanyDB, reversals/sign precision and P&L closing exclusion matching FAROS. No manual export is requested and no SQLQuery/configuration is created. Until that existing source is available, SAP official value and difference stay blank and status NEED CONFIRMATION. Snapshot arithmetic and two internal queries cannot establish MATCHED.

No financial approval, official SAP MATCHED status, phase advance or business UAT completion. SAP business/configuration writes zero. Manual and dependency/data dictionary updated; schema relationships unchanged. Existing audit trails retained, with new signed preparation/mapping/read/detail/completion events. Rollback uses the owned preimages/hunk patch only; new files are listed in the manifest. Never restore entire shared files or erase source/audit/queue history.
'''
with review.open('a', encoding='utf8', newline='') as f: f.write(body)

# Append bytes only: the shared handover contains historical mixed encoding.
h = ROOT / 'docs/HANDOVER_LOG.md'; prefix = load('handover-prefix.json'); raw = h.read_bytes()
assert hashlib.sha256(raw[:prefix['length']]).hexdigest() == prefix['sha256']
marker = 'CLOSING_ALL_COMPANIES_20261222'; assert marker.encode() not in raw
tail = f'''
<!-- {marker} -->
22 December 2026 maintenance: user requested Closing repair for every company. Bounded per-original preparation on existing display queue, max8 originals/batch and45s between-original yield; no worker/resource increases. Source-bound encrypted scheduling hints never replace original authentication. Verified cache lifetime renewal, P&L current/prior projection, Trend ledger prefix and selected-original journal drawer. Green Premium unchanged. Preserve unrelated dirty work, evidence and all finance/security checks.

All active master companies audited: SMA/2, PMI/3, MAP/4 Production version4, IDR; PTI missing source/user-deferred. All9 report/trend tasks READY as responses, CF balances reconciled arithmetically for all3, P&L financially UNMAPPED. November closing SMA222513107.8700, PMI1033113565.8500, MAP-9375367376.8200. Available3-only sum-8119740703.1000 verified, no elimination/full4company claim. Operating detail33/24/11 rows equals each report group, original journals2 rows each read-only. Latest controller CF READY4.672/6.213/2.255seconds; cold282-original rebuild observation1797.773seconds includes code changes/test contention, not SLA. Final display queue empty; native184 reconciliation backlog preserved.

165 backend cases/1441 assertions and39 browser fixture checks passed. Actual sanitized Blade/native assets, no authenticated HTTP browser/Finance UAT claim. HTTP8871 login200/anonymousClosing302/servedJS matches disk.41 migration rows Ran (latest batch37), no schema change; initial scope note's37 count corrected. Prior18/21December sealed evidence unchanged. Finance private register536 candidates (SMA207/PMI207/MAP122); posted-current/prior unknownCOA70/66/21 and OriginalJournal type unproven remain. CF Unallocated, MAP cash-definition review, PTI and independent officialSAPreport comparison remain open; no manual export/newSAPquery/financial approval.

Review/manual/diagram: docs/reviews/CLOSING_ALL_COMPANIES_20261222.md, docs/guides/CLOSING.md, docs/architecture/CLOSING_REPORTS.md. Evidence: docs/evidence/closing/2026-12-22/all-companies-01. Read result-summary, comparison CSV and signed completion receipt. Audit IDs actual {actual['audit_id']}, fresh {fresh['audit_id']}, details {detail['audit_id']}, mapping {mapping['audit_id']}, all authenticated. Reverse only owned patch/new files; preserve mixed-encoding handover prefix bytes and any later append. No phase or canonical UAT revision changed.
<!-- /{marker} -->
'''
with h.open('ab') as f: f.write(tail.encode('utf8'))
assert hashlib.sha256(h.read_bytes()[:prefix['length']]).hexdigest() == prefix['sha256']
(OUT / 'handover-append.txt').write_bytes(tail.encode('utf8'))

pre = load('preimages.json'); patch = ''
for path, checksum in pre.items():
    old = OUT / 'preimages' / path; assert sha(old) == checksum
    before, after = old.read_text(encoding='utf8'), (ROOT / path).read_text(encoding='utf8')
    patch += ''.join(difflib.unified_diff(before.splitlines(True), after.splitlines(True), fromfile='a/'+path, tofile='b/'+path))
(OUT / 'owned-changes.patch').write_text(patch, encoding='utf8', newline='')
p = subprocess.run(['git', 'apply', '--reverse', '--check', '--whitespace=nowarn', str(OUT/'owned-changes.patch')], cwd=ROOT, capture_output=True, text=True)
assert p.returncode == 0, p.stdout+p.stderr
(OUT / 'rollback-check.json').write_text(json.dumps({'reverse_owned_hunks_check': True, 'executed_rollback': False, 'shared_handover_prefix_preserved': True, 'preimages_checked': len(pre)}, indent=2)+'\n')
new = ['faros-app/app/Jobs/PrepareClosingPublication.php', 'faros-app/app/Services/Closing/ClosingPublicationPreparation.php', 'docs/reviews/CLOSING_ALL_COMPANIES_20261222.md'] + [p.relative_to(ROOT).as_posix() for p in (ROOT/'scripts').glob('closing-all-company-*') if p.is_file()]
files = set(pre) | set(new) | {p.relative_to(ROOT).as_posix() for p in OUT.rglob('*') if p.is_file()}
manifest = {'status': 'ALL_AVAILABLE_COMPANY_CASH_FLOW_RECOVERED_FINANCE_OPEN', 'validation': verify | {'lint': len(verify['lint'])}, 'schema_change': False, 'sap_business_or_configuration_writes': 0, 'financial_approval': False, 'official_sap_report_matched': False, 'browser_http_login_verified': False, 'owned_preimages': pre, 'owned_new_files': new, 'handover_append_marker': marker, 'known_limits': ['PTI source deferred', 'P&L categories and unknown OriginalJournal', 'CF Unallocated and MAP cash definition', 'Official independent SAP report unavailable', 'Cold first preparation/shared queue latency'], 'files': {p: sha(ROOT/p) for p in sorted(files)}}
(OUT/'delivery-manifest.json').write_text(json.dumps(manifest, indent=2)+'\n', encoding='utf8')
print(json.dumps({'manifest_sha256': sha(OUT/'delivery-manifest.json'), 'files': len(files), 'reconciliation_rows': len(rows), 'owned_patch_reverses': True}))
