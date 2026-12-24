# Closing chart recovery and parent COA - 23 December 2026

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
| 2026-06 | -5005434523.3800 |
| 2026-07 | -4459472673.9700 |
| 2026-08 | -4145165069.6600 |
| 2026-09 | -9107357753.0900 |
| 2026-10 | -8700530745.8400 |
| 2026-11 | -9612326268.5400 |

Opening1June=-1984483145.2100; November=-9612326268.5400. Native actual graph is visible in **2.336seconds** with six matching points. The proof is canonical/raw GL functional parity, not an independent official SAP financial report comparison. June-November use the selected publication's verified master hierarchy; this does not reconstruct AACT hierarchy changes at every historical date.

## Validation evidence

**137unique focused backend cases/1161assertions**, merged by latest class/test identity. Includes complete Closing feature negatives, shared report engine/ledger/detail/cycle/double-count/history/rounding contracts, picker output bound, wrong currency, source/fact tampering, async metadata and revoked access. All latest cases pass. Original two regression tests failed before the fix as expected. No unrelated application sweep or UAT checklist revision.

**61final native checks** pass: requested PMI parent, three real companies, missing PTI, complete-source/native mapping, exact decimal chart parity, selected account retention/removal/search, bounded DOM, legend, mobile, no selection and no JS error. All9final successful read receipts are signed/authenticated. Completed native runs log out and close normally. One memory-starved probe was interrupted: its exact owned Python PID17748 was verified before stopping, driver/browser exit released memory from306to695MiB, and only its own session was revoked using the authenticated engineering-session checksum. No user browser, other session or managed worker was force-stopped. All requested scopes were then prepared through the existing managed queue with the browser closed; the final61-check run completed normally. Desktop requested-parent and multi-SBU plus mobile captures retained and inspected.

| Native case | Seconds | Basis |
|---|---:|---|
| all-including-missing | 5.531 | Actual chart visible |
| all-including-missing-repeat | 4.583 | Actual chart visible |
| available-sources | 4.603 | Actual chart visible |
| per-sbu | 4.427 | Actual chart visible |
| single-SMA | 2.465 | Actual chart visible |
| single-PMI | 2.244 | Actual chart visible |
| single-MAP | 2.149 | Actual chart visible |
| pmi-parent | 2.336 | Actual chart visible |
| no-selection | 4.628 | Actual chart visible |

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
