> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-03 — visual comparison and verification

Primary [02-bank-reconciliation-premium.png](../../ui-reference/02-bank-reconciliation-premium.png),1672×941. Actual Chrome screenshots use same viewport/deviceScaleFactor1 and reduced motion. [Side-by-side and opacity overlay](../../evidence/ui-03-v3/2026-11-16/comparison.html) also compares previous Bank with final. This is visual inspection and DOM geometry, not an automated similarity percentage.

## Composition and observed corrections

| Region | Reference estimate | Final implementation |
|---|---|---|
| Sidebar / topbar |268 /56px | Accepted shared V3 shell268 /56px |
| Header / KPI |Header y56, four cards y144–242 |Header y56, four cards y144–242 |
| Tabs |y256–296 |y256–297 |
| Three-column workspace |about y311 to926 |y311 to910, extra disclosure below |
| Transaction column |about x280,width484 |x285,width480.953px |
| Detail column |about x774,width594 |x775.953,width594.125px |
| Insight column |about x1378,width286 |x1380.078,width282.906px |

Bounds from reference are manually estimated; actual final geometry is recorded in [geometry.json](../../evidence/ui-03-v3/2026-11-16/after/geometry.json). Shared shell matches the accepted V3 interpretation. Small spacing/raster/font/icon differences remain.

First capture found inherited line heights/default list and definition-list margins making small labels tall, excessive candidate/allocation spacing and actions outside the visible panel. Explicit compact line heights, table padding, list margins and evidence spacing corrected these. Initial scenario uses two invoice rows to demonstrate partial allocation as in reference, retaining add-all capability. Initial full browser attempt60 PASS/2 FAIL is preserved under attempt-1: action bottom missed the intended panel padding by6px; evidence-row spacing was tightened and final fold check passes. The other failure was a local data: SVG calendar icon emitted by Chrome's native date input incorrectly classified as remote. Checker now explicitly accepts inline SVG resources while still rejecting external/business requests; no application security policy or network guard was relaxed.

## Deliberate differences

- Three matched, three review, one unmatched, one separate transfer;37.5% quality and12.5m illustrative difference use original fixture, replacing mockup1845/86/69/92.3%/243.75m. No invented prior-period percentage, duplicate count, tolerance or verified journal balance.
- Default incoming75m has AR25m+30m=55m allocated and20m remaining; add third20m reaches zero but status remains Review. Holding200m has no fabricated candidate. Outgoing120m uses original AP40m+35m+45m. Payment and invoice figures are not summed together.
- Transfer subtypes grouped under existing canonical Transfer tab; Laporan retained. New backend routes/config or workflow were not created for mockup labels.
- Context is actual fixture company/snapshot and actual authenticated profile. SAP disconnected; source local. Review/issue/import/evidence disabled; Draft explicitly browser-only. Duplicate/evidence/journal unknowns stay visible.
- Reference logo/lighthouse/city/portrait are interpreted through accepted V3 code-native assets and system typography. Data dense panels use compact labels and inner scrolling when content expands or viewport is shorter. At1024 columns reflow and at390 stack vertically; no body horizontal overflow. Human visual approval remains required.

## Test results and screenshots

**57 PHPUnit tests/612 assertions PASS; final browser62 PASS/0 FAIL with14 screenshots.** Before5/5 with3 screenshots, first/review5/5 with3 screenshots each; failed full attempt retained. [PHPUnit output](../../evidence/ui-03-v3/2026-11-16/phpunit.txt), [JUnit](../../evidence/ui-03-v3/2026-11-16/phpunit.xml), [final browser](../../evidence/ui-03-v3/2026-11-16/after/browser-results.json). Manual includes coverage and known limits. No real business-engine, SAP or financial validation pass is claimed. QA cleanup confirmed.

| State | Actual screenshot |
|---|---|
| Before / final | [Before](../../evidence/ui-03-v3/2026-11-16/before/03-bank-1672x941.png), [Final1672×941](../../evidence/ui-03-v3/2026-11-16/after/03-bank-1672x941.png) |
| Invalid allocation | [Error](../../evidence/ui-03-v3/2026-11-16/after/04-invalid-allocation.png) |
| Missing candidate | [Holding](../../evidence/ui-03-v3/2026-11-16/after/05-holding-no-candidate.png) |
| Outgoing AP allocation | [Outgoing](../../evidence/ui-03-v3/2026-11-16/after/06-outgoing-allocation.png) |
| Empty filter | [Empty](../../evidence/ui-03-v3/2026-11-16/after/07-empty-search.png) |
| Intercompany / reports | [Transfer](../../evidence/ui-03-v3/2026-11-16/after/08-intercompany-example.png), [Report unavailable](../../evidence/ui-03-v3/2026-11-16/after/09-no-approved-report.png) |
| Failed GET / retry | [Error](../../evidence/ui-03-v3/2026-11-16/after/10-request-error.png) |
| Responsive | [1600](../../evidence/ui-03-v3/2026-11-16/after/11-bank-1600.png), [1440](../../evidence/ui-03-v3/2026-11-16/after/11-bank-1440.png), [1024](../../evidence/ui-03-v3/2026-11-16/after/11-bank-1024.png), [390](../../evidence/ui-03-v3/2026-11-16/after/11-bank-390.png) |
| Accepted page preservation | [Dashboard](../../evidence/ui-03-v3/2026-11-16/after/01-dashboard-preserved-1672x941.png), [Statements](../../evidence/ui-03-v3/2026-11-16/after/02-statements-preserved-1672x941.png) |

Dashboard and Statements before/final screenshots have equal SHA-256 in fresh desktop capture conditions. Source hash audit preserves approved page view/CSS/JS, old fixtures/reference assets/migrations/auth/routes/controller and all prior evidence. See delivery-validation.json and inventory-diff.json in evidence. UI-03 awaits approval before UI-04.

The initial delivery audit ran link validation before generating inventory-diff.json and recorded that not-yet-created link as missing. That report is retained as delivery-validation-initial.json. Final audit runs after artifact generation and verifies the link exists; no application change was needed for this audit ordering correction.
