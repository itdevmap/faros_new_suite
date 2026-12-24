# Focused regression results

Final merged evidence: **59 unique cases PASS, 0 FAIL, 718 assertions** in [test-summary.json](../../evidence/weekly-budget-master/2026-12-17/test-summary.json). Latest result per class/method is used, never the sum of repeated runs. All earlier failed attempts remain on disk and in the attempt manifest.

| Evidence | Scope / result |
|---|---|
| financial-final.xml | 29 cases / 273 assertions: original plan/partial AR/AP/non-AP, approvals/freeze/revision, approved actual, reports, scale/source negatives plus receipts/restricted cash and dated funding |
| restricted-final.xml | 16 / 196: daily Decimal projection, unknown/negative, reserve portion, six-tab/controller/source/RBAC/worker roundtrip |
| dependencies.xml | 15 / 258: original invoice search/pagination/source/currency/tamper, AR/AP source access, Bank-GL history/permission, SAP read-only/immutable idempotent snapshot |
| worker-actual-cutoff-final.xml | 3 / 35: anonymous-Auth worker, verified non-AR actual/native-AR rejection, cutoff retry |
| funding-reserve-final.xml | 2 / 18: two-leg neutrality and reserve later-week payroll |
| bookmark-related-tabs.xml | 2 / 31: canonical legacy bookmark/source and original tabs |
| visual-fixture-final.xml | 1 / 10: 13 configured companies / 61 accounts, read-only fixture rendering |
| summary-report-final.xml | 3 / 35: non-AR included in Ringkasan, scoped approved exports/print, native reserve overview |

Rows overlap; the unique-case merge is authoritative. Baseline before implementation was 5 cases / 99 assertions, plus 41 before-browser checks. Final browser actual 69/69 + synthetic 67/67 = **136 checks**.

Verified negatives include missing/provisional cut-off, missing minimum cash, data/date/source/CompanyDB mismatch, currency isolation, unauthorized reader/company, stale versions and concurrent edit conflicts, over-allocation/duplicate invoice or manual reference across accounts, smaller draft preserving approved reservations, AP/AR smuggling, invalid actual direction/internal transfer/native AR, missing history, immutable approved versions, future AR not funding cash and later-week payroll reservation. Multi-currency is segregated; there is no guessed FX conversion. Positive tests cover partial receipt/payment, cost add/edit/remove, review/reject/revision/approval, linked actual/variance, funding pool and cash-neutral consolidation.

Engineering failures found and fixed: Blade print directive syntax, fixture stale version/API shape, worker user resolver reset and actual fixture identity. Disk exhaustion during edit was recovered before testing; full owned controller was syntax checked and all final focused cases passed. No negative test was disabled. Business UAT checklist and phase remain unchanged. No unrelated full application sweep or live SAP certification.

Not accepted yet: central recurring installment register (contract 16), official real-week approved financial result (no plan exists), end-to-end browser performance SLA (none supplied), pixel-perfect match to missing WebP. These are not labelled PASS.
