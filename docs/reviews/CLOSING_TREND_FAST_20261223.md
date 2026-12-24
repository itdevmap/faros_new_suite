# Closing Trend speed and selected COA - 23 December 2026

User-authorized maintenance delivered locally. Prepared actual Trend entry and COA changes now render below 5 seconds for SMA, PMI and MAP; selected codes/names remain visible above the chart and in filter chips. The Green Premium theme and other menu implementations are retained. This is not an unconditional cold-publication SLA or Finance acceptance.

## Cause and implementation

Previously the report identity included selected COA/chart mode, so each choice queued another complete source/report calculation. Trend also performed P&L and Cash Flow work while looping raw journal lines. Original source history still must be authenticated, but repeatedly decoding its journals to rebuild the same monthly GL totals is unnecessary.

ClosingTrendSeries consumes the existing authenticated monthly ledger proof. The existing prefix guard verifies whole-month segment boundaries, duplicate journals and all account identities before those sums are used. Missing/partial summary proof falls back to canonical journal lines. Monthly net amounts, negative debit/credit reversals, display signs, previous-month changes and historical balances retain exact decimals. Trend no longer derives unrelated official P&L/CF figures. ClosingLedgerHistory is byte-identical to the preimage: its original summary writer, evidence binding and cache identity are preserved.

One actor/source/period/currency-bound encrypted prepared report now includes all available series. Report identity ignores only selected COA and chart mode. Fresh permissions, company/source/environment/CompanyDB/version, all current source/publication/facts proof, original mutation fence, definitions, configuration and code hashes are still read before access. Detail identity retains its exact selected COA binding. On response, only selected series/matrix columns are exposed; catalog remains selectable. Unknown COA is rejected against the verified catalog and cannot poison another selection's cache. Existing limits/expiry/encryption/worker guards remain; no global cache flush, extra worker capacity or forced worker stop.

Pending markup retains submitted selections even before the verified catalog exists. Such escaped fallback identities explicitly say metadata is not available; they provide no invented name or amount. Applied COA code/name is server-rendered above the graph; draft checkbox tags are distinct from applied values. No CSS or JavaScript logic change was necessary.

## Actual evidence

Native authenticated Chrome, June-November 2026, same retained Production publications:

| Company | Enter Trend/catalog | Apply 2 COA, chart/table visible | Change COA + Per SBU |
|---|---:|---:|---:|
| SMA | 3.964 s | 3.070 s | 2.521 s |
| PMI | 2.141 s | 1.985 s | 2.339 s |
| MAP | 1.734 s | 1.619 s | 1.509 s |

Timers include native navigation and mounted actual graph/table, not merely HTTP 200 or PREPARING. 38 final native checks passed including correct scope, exact selection, visible names, real figures, <5 second apply and mobile overflow. Nine captured chart series match the canonical actual journal-line calculations exactly. Desktop SMA/MAP and mobile MAP captures were visually inspected. Successful read receipts: all 9 signed/authenticated. Browser sessions logged out and closed normally.

All-account exact report parity: SMA 1,004 accounts, PMI 1,101 and MAP 830. Same authenticated source data: raw journal computation 26.413/61.104/3.397 seconds versus monthly computation 0.257/0.537/0.193 seconds, respectively. Source authentication itself remained 10.914/6.306/6.017 seconds in these diagnostic runs. These are technical same-source/canonical-reader comparisons, not independent official SAP report reconciliation.

236 unique focused backend cases / 1,760 assertions pass, with latest overlapping results merged by class/test identity. Includes all Closing unit contracts, full Closing feature/security/permission/detail coverage, and directly related Global Source tests. No unrelated module sweep. Final two Blade cases repeated after punctuation encoding correction: 2/23, already included in the unique total. One initial assertion still expected two raw journal reads; updated to zero after exact report parity passed. Initial/refinement runs are retained.

Initial native harness retained a 297.449 second catalog preparation during code rollout and source re-verification. Its first selection attempt used hidden option innerText (empty), selected unknown-basis fallback accounts and waited for an unavailable graph; corrected to textContent and actual nonzero sample identities. A second harness attempt timed SMA apply at 2.780 seconds, then its changing :checked nth locator skipped the remaining checkbox; corrected to repeatedly uncheck the first matched control. These failed attempts are evidence, not successful target timings. Final run uses native checkbox interactions and all checks pass. Unicode separators introduced through the shell were corrected before the final run.

## Remaining limits

New/changed/expired source evidence or an unprepared period still requires the original full authentication and managed queue; first preparation is not guaranteed below five seconds. PTI remains intentionally without an active source. Unknown account basis/sign, incomplete history/currency/mapping and missing members keep their original unavailable states. Existing confirmed closing-journal/P&L policies and amounts are preserved. There is no SAP write, source reset, new SQLQuery/configuration, FX conversion, intercompany elimination, official SAP MATCHED or financial approval.

## Files, relationships and rollback

Owned runtime hunks: ClosingReport.php (Trend consumer/skip unrelated arithmetic), ClosingDisplay.php (shared series identity/preparation and selected response), new ClosingTrendSeries.php, closing/index.blade.php and closing/selection.blade.php (visible/persistent choices). Focused test additions in ClosingDisplayTest, ClosingLedgerHistoryTest and ClosingReportTest. JS/CSS, ClosingLedgerHistory writer, source/authentication/financial engines, schema and permissions are unchanged. Task-specific helpers, preimages, XML, actual parity, screenshots, audit evidence, owned patch and manifest are in docs/evidence/closing/2026-12-23/trend-fast-01/.

```mermaid
flowchart LR
  SAP[Existing read-only SAP sync] --> Publication[Immutable source publications]
  Publication --> Proof[Fresh original source authentication]
  Proof --> Ledger[Existing verified monthly ledger proof]
  Ledger --> Guard[Whole-month / duplicate / COA guard]
  Guard --> Series[ClosingTrendSeries exact GL movements]
  Series --> Cache[Actor source currency period encrypted series]
  ACL[Fresh company permissions + publication version] --> Cache
  Cache --> Selected[Selected COA chart and matrix]
  Selected --> UI[Visible applied COA names and persistent choices]
  Selected --> Detail[Existing authorized canonical drill-down]
```

No new table/column/index/relationship; existing 42 migrations all Ran. Data dictionary and business ERD unchanged: Company -> SapDataSource -> completed run -> immutable snapshot/rows, source proof and existing signed audit. Display supervisor refreshed cooperatively after code, healthy with zero failures and no stop flag. Existing detached web retained. 705 prior sealed evidence artifact hashes unchanged. Handover appended as bytes, preserving its pre-existing encoding/prefix.

Manual: [Tren COA](../guides/CLOSING_TREN_COA.md). Rollback only owned.patch in reverse after reviewing shared-file changes; never restore complete preimages or delete source/ledger/audit/generation history. New helper is a disposable consumer, not an evidence replacement. No migration rollback or business phase advancement. Completion receipt in the evidence directory is engineering verification only.
