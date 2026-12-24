from pathlib import Path
import json,hashlib,difflib,datetime,subprocess
ROOT=Path(__file__).resolve().parent.parent
R=ROOT/'docs/evidence/closing/2026-12-23/trend-chart-01'
assert not (R/'delivery-manifest.json').exists()
b=json.loads((R/'browser-final-supported.json').read_text());assert len(b['checks'])>60 and all(x['passed'] for x in b['checks']) and not b['errors']
t=json.loads((R/'test-index.json').read_text());a=json.loads((R/'account-audit.json').read_text());raw=json.loads((R/'parent-raw-proof.json').read_text());audit=json.loads((R/'access-audit-complete.json').read_text());assert raw['exact_equal'] and audit['all_authenticated']
inventory=json.loads((R/'inventory.json').read_text())
companies=[{'company':c['company_code'],'company_id':c['id']} for c in inventory['companies'] if c['is_active'] and any(source['company_id']==c['id'] and source['is_active'] and source['environment']==a['source']['environment'] for source in inventory['sources'])]
times=[{'case':x['case'],'seconds':x['seconds'],'initial_preparing':x.get('initial_preparing',False)} for x in b['timings'] if 'seconds' in x]
parent=next(x for x in b['timings'] if x['case'].startswith('pmi-parent') and not x.get('initial_preparing'))
summary={'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'status':'VERIFIED_PMI_PARENT_AND_MULTI_SBU_CHART','backend_tests':t['tests'],'assertions':t['assertions'],'browser_checks':len(b['checks']),'authenticated_access_audits':audit['expected'],'companies':companies,'requested_parent':a['code'],'parent_children':len(a['descendants'])-1,'parent_browser_seconds':parent['seconds'],'parent_monthly_values':raw['raw_closing_series'],'timings':times,'performance':b.get('performance',[]),'schema_change':False,'migrations_ran':42,'sap_business_or_configuration_writes':0,'financial_approval':False,'official_sap_report_matched':False,'cold_publication_guaranteed_under_5s':False}
(R/'result-summary.json').write_text(json.dumps(summary,indent=2))
rows='\n'.join('| '+x['case']+' | '+str(x['seconds'])+' | '+('Initial source preparation' if x['initial_preparing'] else 'Actual chart visible')+' |' for x in times)
report=f"""# Closing chart recovery and parent COA - 23 December 2026

User request: missing Trend graph; clarified PMI COA **2.1.2.11 Hutang Dagang**. Implemented and verified on retained actual SAP publications. No Finance/template approval or business phase promotion.

## Proven causes

The earlier speed delivery tested selected leaf accounts within one company. It missed source-qualified COA across several companies and a selected company without a source: native baseline selected three real COA across SMA/PMI/MAP plus deferred PTI, mounted JS without errors, but emitted all-null aggregate curves and zero SVG. Global source incompleteness also hid already verified component values.

The user's specific PMI account is a non-posting title (`ActiveAccount=tNO`, AccountLevel5, AccountType at_Other). Its direct native Balance is zero and official report basis/sign were unmapped. Its12 children include legacy codes outside the parent's textual prefix. Direct postings of the title alone cannot describe the group's GL balance. Native account names/UDF flags were not used to guess a liability sign or category.

## Implemented behavior

ClosingTrendAccounts follows authenticated parent identities within each source. Every original posting contributes once to itself and each ancestor; parent direct postings are retained and repeated consolidation keys deduplicate. Cycles fail closed. No code-prefix membership or cross-company hierarchy join. This is used only for Trend; existing CF/P&L calculations and confirmed closing-entry rules retain their behavior.

Known report basis/sign takes priority. Otherwise the Trend explicitly offers **gl_closing: Saldo GL (debit - kredit)**, using signed raw journal net with full inception/history proof. Negative means net credit. Source accounts, UDFs, report profiles, group classifications and normal balance direction are not modified. Official report mapping remains **UNMAPPED**, visibly disclosed. Incomplete history still produces null; no invented opening/zero. The source's current master Balance is never substituted for a historical month.

Canonical Trend detail resolves the same source-specific descendant membership and the target's sign/basis, while rows retain their actual posting account/name. Full detail sum must match the displayed balance; original scope, permission, period and history guards remain. An incomplete selected company continues to block broad detail; the UI directs users to select a complete SBU.

For multiple SBU with unmatched native accounts or missing members, graph curves show verified individual companies with company labels. Complete explicit mappings still produce the exact consolidated curve. Partial totals remain N/A, source issues remain visible, and no intercompany elimination or FX conversion is claimed.

The picker now renders at most100 initial result options plus all selections, retaining the full authorized searchable catalog as escaped JSON. Search/clear preserves selected hidden controls, tag removal stays removed, and the existing20-account validation remains. UDF labels are preserved. Native tests caught search blur regenerating tags before an X click; updates now respond only to checkbox changes. DOM-authoritative retention avoids stale selection references. This changes presentation capacity, not financial/report/source limits.

Async index metadata preparation and cached/pending display selection share the existing request-bound BankDisplayReadScope so authenticated currency facts can be reused. Full synchronous calculation, audit and rendering remain outside this envelope; there is no request-to-request memo or skipped fresh ACL/proof. Existing encrypted source/period/version/actor/cache guards and report-series reuse remain.

## Actual requested account proof

Company/source: PMI / Production / source3 / version4;12 children plus parent13identities. Full historical proof is complete. Independent adjacency traversal, verified historical prefix and **1,513 actual raw journal lines** from June-November reproduce every monthly result exactly:

| Month | Signed closing GL, IDR |
|---|---:|
"""+'\n'.join('| '+m+' | '+v+' |' for m,v in raw['raw_closing_series'].items())+f"""

Opening1June=-1984483145.2100; November=-9612326268.5400. Native actual graph is visible in **{parent['seconds']}seconds** with six matching points. The proof is canonical/raw GL functional parity, not an independent official SAP financial report comparison. June-November use the selected publication's verified master hierarchy; this does not reconstruct AACT hierarchy changes at every historical date.

## Validation evidence

**{t['tests']}unique focused backend cases/{t['assertions']}assertions**, merged by latest class/test identity. Includes complete Closing feature negatives, shared report engine/ledger/detail/cycle/double-count/history/rounding contracts, picker output bound, wrong currency, source/fact tampering, async metadata and revoked access. All latest cases pass. Original two regression tests failed before the fix as expected. No unrelated application sweep or UAT checklist revision.

**{len(b['checks'])}final native checks** pass: requested PMI parent, three real companies, missing PTI, complete-source/native mapping, exact decimal chart parity, selected account retention/removal/search, bounded DOM, legend, mobile, no selection and no JS error. All{audit['expected']}final successful read receipts are signed/authenticated. Completed native runs log out and close normally. One memory-starved probe was interrupted: its exact owned Python PID17748 was verified before stopping, driver/browser exit released memory from306to695MiB, and only its own session was revoked using the authenticated engineering-session checksum. No user browser, other session or managed worker was force-stopped. All requested scopes were then prepared through the existing managed queue with the browser closed; the final61-check run completed normally. Desktop requested-parent and multi-SBU plus mobile captures retained and inspected.

| Native case | Seconds | Basis |
|---|---:|---|
{rows}

Initial browser/full-SBU observations exceeded5seconds (including7.508s before picker/memo changes, and about5.3-5.5s during later cold-browser checks); retained performance records explicitly include failures. Same-context prepared repeats and individual companies are reported separately. New/expired source publication preparation can take much longer (e.g.130.848s observed) and is not claimed as a sub5second pass. The graph repair does not guarantee a universal cold-load SLA.

Earlier native runs also caught the search-blur/tag-removal defect; failed artifacts and event trace are retained. Controller metadata/picker changes were verified with fresh tests; no hidden test bypass or monetary rounding fix. Background automatic audit recorded SAP_CONNECTION_REFUSED on23December; this task used retained authenticated history and did not verify current SAP network reachability or claim fresh live extraction.

## Ownership, data dictionary and rollback

Owned runtime: new ClosingTrendAccounts; focused Trend hunks in ClosingReport/ClosingDetail/ClosingDisplay, async index block in ClosingController, Closing index/selection views and Closing JS. Focused tests in ClosingReportTest/ClosingLedgerHistoryTest. Helpers/docs/evidence are task-specific. Shared foreign P&L name/confirmed-journal policies and other modules are retained.

Service dictionary: catalog.basis=gl_closing and gl_fallback=true designate raw debit-minus-credit closing with report basis UNMAPPED. Existing basis movement/closing retains configured meaning. series/matrix now include declared descendants once for selected parents. A partial chart uses explicit company_id components; company_id=null remains a fully available configured aggregate. Existing source/profile checksums are unchanged by the presentation fallback; implementation hashes bind the new read model.

```mermaid
flowchart LR
  P[Immutable SAP publications] --> A[Original source and history authentication]
  A --> L[Existing monthly GL proof]
  A --> H[Source-qualified parent identities]
  H --> T[Cycle-checked ancestor paths]
  L --> R[Exact per-parent monthly balances]
  T --> R
  R --> C[Existing encrypted actor/source/period cache]
  ACL[Fresh permissions and publication version] --> C
  C --> UI[Verified company curves / explicit raw GL basis]
  UI --> D[Canonical matching descendant drill-down]
```

No table, column, index or business relationship change;42migrations retained. Original ClosingLedgerHistory writer/cache is byte-unchanged; no source reset, queue purge, forced worker kill, resource ceiling increase or SAP business/configuration write. Existing managed display worker reloaded cooperatively after service changes. Handover is appended as bytes, preserving its historical mixed encoding. Rollback owned.patch only after checking shared edits; retain the new helper until managed workers have cooperatively refreshed, and keep all source/ledger/audit/generation history. No migration rollback.

Manual: [Grafik Tren COA](../guides/CLOSING_TREN_COA_GRAFIK.md). Requested screenshot: evidence/closing/2026-12-23/trend-chart-01/pmi-hutang-dagang.png. Completion/manifest are engineering verification only. PTI remains user-deferred; official report comparison and Finance mapping approval remain separate.
"""
(ROOT/'docs/reviews/CLOSING_TREND_CHART_20261223.md').write_text(report,encoding='utf-8')
owned=['faros-app/app/Services/Closing/ClosingTrendAccounts.php','faros-app/app/Services/Closing/ClosingReport.php','faros-app/app/Services/Closing/ClosingDetail.php','faros-app/app/Services/Closing/ClosingDisplay.php','faros-app/app/Http/Controllers/ClosingController.php','faros-app/resources/views/closing/index.blade.php','faros-app/resources/views/closing/selection.blade.php','faros-app/public/js/closing.js','faros-app/tests/Feature/ClosingReportTest.php','faros-app/tests/Unit/ClosingLedgerHistoryTest.php']
patch=''
for f in owned:
 pre=R/'preimages'/f;old=pre.read_text().splitlines(keepends=True) if pre.exists() else [];new=(ROOT/f).read_text().splitlines(keepends=True)
 patch+=''.join(difflib.unified_diff(old,new,fromfile='a/'+f if old else '/dev/null',tofile='b/'+f))
(R/'owned.patch').write_text(patch,encoding='utf-8');q=subprocess.run(['git','apply','--reverse','--check','--ignore-whitespace',str(R/'owned.patch')],cwd=ROOT,capture_output=True,text=True);(R/'rollback-check.json').write_text(json.dumps({'exit_code':q.returncode,'output':q.stdout+q.stderr}));assert q.returncode==0,q.stderr
for f,block in [
 ('docs/architecture/CLOSING_REPORTS.md','\n\n<!-- CLOSING_TREND_CHART_20261223 -->\nTrend-only parent aggregation follows source COA parent identities, preserves direct postings and deduplicates ancestor keys. Unmapped report basis uses explicitly labeled gl_closing (raw debit-credit), with full history required and Finance mapping still UNMAPPED. Partial scopes expose company components while total remains N/A; complete mappings unchanged. Search catalog retains all authorized choices with100option DOM bound. Index async metadata shares request-only evidence memo; no source/ledger/schema change. Detail uses the same descendants/sign and exact report-total guard. Review ../reviews/CLOSING_TREND_CHART_20261223.md; manual ../guides/CLOSING_TREN_COA_GRAFIK.md.\n<!-- /CLOSING_TREND_CHART_20261223 -->\n'),
 ('docs/guides/CLOSING_TREN_COA.md','\n\n23December follow-up: parent accounts now aggregate authenticated child identities including legacy codes. Missing report basis is explicitly shown as raw Saldo GL (debit - kredit), Finance UNMAPPED; history remains mandatory. Missing/mismatched SBU no longer hide verified individual curves; incomplete totals remain N/A. See CLOSING_TREN_COA_GRAFIK.md and ../reviews/CLOSING_TREND_CHART_20261223.md.\n'),
 ('docs/HANDOVER_LOG.md',f'\n\n## CLOSING_TREND_CHART_20261223\n\nUser clarified PMI2.1.2.11 HutangDagang: nonposting title with12children including legacy nonprefix codes. New Trend-only source-qualified ancestor roll-up, direct posting retained once, cycle/double-count guards, explicit raw GL debit-credit fallback with Finance mapping UNMAPPED and full history required. Canonical detail matches descendants/sign; source/profile/CF/P&L rules unchanged. Native multi-SBU components no longer hidden by missing PTI or unmapped consolidation; totals stay N/A. Picker100DOM/fullauthorizedsearch retains selection and fixes blur/X click. Async metadata shares existing request-only scope; no cross-request proof/ACL cache.\n\nActual1513rawJune-Novjournal lines plus verified opening exactly reproduce six PMIbalances, Nov=-9612326268.5400. Requested parent graph{parent["seconds"]}s;{t["tests"]}tests/{t["assertions"]}assertions, {len(b["checks"])}nativechecks and{audit["expected"]}authenticated access audits. Initial cold browser/all-SBU >5s and new-publication waits retained; no universal cold SLA, official SAP MATCHED or Finance approval. PTI remains deferred; background network refusal not repaired or live-verified here.\n\nRuntime ownership10files listed in owned-files.json; review docs/reviews/CLOSING_TREND_CHART_20261223.md; manual docs/guides/CLOSING_TREN_COA_GRAFIK.md; evidence docs/evidence/closing/2026-12-23/trend-chart-01.42migrations and original ledger writer unchanged; no SAP write, reset, purge, forced kill, ceiling increase or phase advance. Source worker reload cooperative, UI captures inspected. Roll back owned patch only, retain helper until worker refresh and all source/audit history. Historical handover byte prefix preserved.\n')]:
 p=ROOT/f;before=p.read_bytes()
 with p.open('ab') as h:h.write(block.encode('utf-8'))
 assert p.read_bytes()[:len(before)]==before
 (R/(p.stem+'-prefix.json')).write_text(json.dumps({'bytes':len(before),'sha256':hashlib.sha256(before).hexdigest(),'prefix_preserved':True}))
(R/'owned-files.json').write_text(json.dumps(owned,indent=2))
files=owned+['docs/reviews/CLOSING_TREND_CHART_20261223.md','docs/guides/CLOSING_TREN_COA_GRAFIK.md','docs/guides/CLOSING_TREN_COA.md','docs/architecture/CLOSING_REPORTS.md','docs/HANDOVER_LOG.md']
files += [str(p.relative_to(ROOT)).replace('\\','/') for p in (ROOT/'scripts').glob('closing-trend-chart-*') if p.is_file()]
files += [str(p.relative_to(ROOT)).replace('\\','/') for p in R.rglob('*') if p.is_file() and p.name not in ['delivery-manifest.json','completion.json']]
m={'status':summary['status'],'files':{f:hashlib.sha256((ROOT/f).read_bytes()).hexdigest() for f in sorted(set(files))},'schema_change':False,'migrations_ran':42,'financial_approval':False,'official_sap_report_matched':False,'sap_business_or_configuration_writes':0,'cold_load_sla_verified':False}
(R/'delivery-manifest.json').write_text(json.dumps(m,indent=2));print(json.dumps({'tests':t['tests'],'assertions':t['assertions'],'native_checks':len(b['checks']),'files':len(m['files']),'parent_seconds':parent['seconds']}))
