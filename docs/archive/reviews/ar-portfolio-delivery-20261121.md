> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AR outstanding, aging and due-date analysis delivery

Authorized enhancement started21November2026, verified21NovemberUTC/22NovemberWIB. The operational AR view now analyzes every invoice captured in the selected snapshot, using a distinct SAP-extraction balance basis. Previously all operational KPI depended on historical allocation/IR proof; this incorrectly withheld valid source current balances and due-date information. Historical source evidence remains available as a separate basis and is not certified from current paid-to-date.

## Actual result, SMA Testing

Source1/company1/version3/Testing/IDR. Existing immutable snapshot fa3c6228-42d5-45a1-968b-478916f8c382 captured18November2026 07:55:18UTC /14:55:18WIB; document window1September-18November. New completed signed AR run04849eb5-ad04-400c-930c-b9c41dde5724. Native source shapes:926 invoices, all one installment;715 active invoices with zero native balance,199 open,12 cancellation/reversal documents excluded. No currency or amount/aging quality conflicts in this selected portfolio.

| Metric | Invoice count | Amount IDR |
|---|---:|---:|
| Outstanding invoice balance | 199 | 1,758,399,527.71 |
| Overdue | 55 | 524,483,130.66 |
| Due on snapshot date | 5 | 25,201,984.38 |
| Due Soon:next7days | 17 | 28,711,538.58 |
| Not Yet Due (includes Due Soon) | 139 | 1,208,714,412.67 |
| Aging0-30days (includes day0 due today) | 59 | 543,529,127.04 |
| Aging31-60days | 1 | 6,155,988.00 |
| Aging61-90days | 0 | 0.00 |
| Aging>90days | 0 | 0.00 |

The day0 portion is not overdue. Future/0-30/31-60 aging sums exactly to outstanding. Due Soon is a subset of future, not an additional amount. Four contractual due ranges day0-6/7-13/14-20/21-27 contain Rp43,969,404.10 /137,474,057.39 /91,545,116.95 /94,482,911.34. These are tagihan due, not certain future receipts. Top5 customers and top10 collection-priority invoices use known native balance/days overdue and working drill-downs.

Existing FAROS historical matching stays530 MATCHED/Rp514,535,121.27,384WAITING_SOURCE,6review,6discrepancy, with396 strict open balances still unproved. Native SAP settled715 is a separate source fact, not715 FAROS verified matches. Current outstanding known0-unknown and strict historical unknown396 are tracked separately. Monetary source recognition does not create a claim, approval, settlement or cash plan.

Known incoming unapplied subtotal Rp26,275,164.81 is displayed with a subtotal label;602 residuals remain unverified, so it is not called the final total. These unknowns and unapplied CM/IP cannot be implicitly netted into invoice balances. All figures above are for invoice documents inside this snapshot/window, not certified whole-company customer-ledger Aging or all13 companies. Older invoices/opening JE outside the window, new data after extraction and unapplied credit documents require further source coverage. No successful new live SAP connectivity is claimed; no new source synchronization was needed for cache analysis.

## Changes and controls

New ArPortfolio calculates a currency-correct native portfolio, guards canceled/reversal/invalid-paid/DP contracts, separates balance/date coverage and supports verified installment aging. New ArPortfolioView projects authenticated signed portfolio values through materialized MySQL8 JSON_TABLE for server-side filters/sort/pagination. ArAnalysis signs per-document portfolio and result-ID index without changing original immutable INDEX format. Controller defaults to snapshot while old service callers retain cutoff; source-basis search/navigation preserved. UI adds basis control/native paid/open/date details, five visible aging buckets, subtotal coverage, due-state filters, four-week contract schedule, collection priorities and customer drill-down. AR Aging/Outstanding put portfolio analysis ahead of invoice list; historical GL proof is separately expandable. Existing mint brand/sidebar/assets retained.

Strict financial settlement, claims, approvals, SAP status and forecast stay separate. No SAP business write or financial policy change, no source/config/role/grant mutation, no migration (30 migrations/68 tables). Both basis choices and permission/source/currency/cutoff guards remain enforced server-side. See [design/relationship dictionary](ar-portfolio-design-20261121.md), [manual](../guides/ar-portfolio-analysis.md).

## Tests and visual checks

63 unique focused tests/418 assertions passed in the main suite, including native portfolio8unit+4feature cases, prior AR automation11, AR workspace29, UI2, recommendations8, Working Capital approval negative1. Subsequent4-case native view/filter tests passed after each materialization/summary fix (latest38 assertions); the final current/historical render case passed again after UI changes (12 assertions). No failures hidden, no financial negative bypassed. JUnit and latest per-test provenance are in [evidence](../../evidence/ar-portfolio/2026-11-21/test-results.json). This is technical verification, not business UAT or a full unrelated module sweep. The actual original signed run's2213-entry manifest remains authenticated without recertifying its stale engine as current.

Actual Chrome:dashboard shows native totals; overdue55,Due Soon17,future139,Outstanding199 and cutoff-basis926 row filters allHTTP200/correct; cutoff total remains unknown. Five aging cards visible, historical GL separate/collapsed, expanded analysis four metrics/10 collection rows, top5 customers, desktop1672x941 and mobile390x844 no horizontal page overflow. Screenshot labels are display-only customer redactions. No actual financial form submitted. Own browser incognito/logged out/closed; credentials read hidden and not scripted. [Dashboard screenshot](../../evidence/ar-portfolio/2026-11-21/browser/portfolio-dashboard-final.png), [aging analysis](../../evidence/ar-portfolio/2026-11-21/browser/aging-analysis-final.png), [mobile](../../evidence/ar-portfolio/2026-11-21/browser/portfolio-mobile-final.png), [checks](../../evidence/ar-portfolio/2026-11-21/browser-checks.json).

Initial actual browser attempts exposed repeated encrypted-payload decryption and merged JSON_TABLE evaluation that hit30s execution timeout. Cached the already authenticated payload once/run and materialized the signed relation once without truncation or integrity bypass. Final actual workspace diagnostic0.917s/576.44ms SQL, five filter HTTP calls0.519-1.051s. These are individual actual-source measurements, not a new15k/10-user P95 or Production SLA claim. Failures and corrections are retained in development-observations. No broader load claim is fabricated.

## Preservation and handover

One new signed AR analysis and2213 result rows added (runs6->7;results13278->15491). Actual3cases/3snapshots/221Bank allocations/0AR claims/settlements/tasks/cash plans retained. Source/company/security fingerprints and schema unchanged. Full final local/Testing audit chains valid in evidence, no active own QA data; canonical UAT/30migration files/security/multi-company changes protected. Old source automation and Bank global/unlimited/reference waiver retained. Idle worker4464 gracefully reloaded to hidden local23984/512M; web/intake preserved and queue empty. No forced process kill, source snapshot overwrite, DB reset or Production deployment.

Changed file manifest/preimages/normalized patch and archives are under docs/evidence/ar-portfolio/2026-11-21. Rollback only owned deltas after current-hash comparison; preserve all signed source/analysis/finance/audit and later unrelated work. Request normal authorized analysis for a restored engine if needed. New additive files may remain unused. Existing external12-company/report readiness, historical/IR/complex-DP evidence and Gmail waiting configuration remain; no repeated phase approval required by the explicit user authorization.
