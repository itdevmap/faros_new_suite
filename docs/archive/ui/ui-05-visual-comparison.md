> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-05 — visual comparison and verification

Target [image05](../../ui-reference/05-ap-reconciliation-premium.png),1672×941. [Offline side-by-side and opacity overlay](../../evidence/ui-05-v3/2026-11-16/comparison.html) compares original AP shell/final/reference. Actual Chrome screenshots use deviceScaleFactor1 and reduced motion. Visual inspection plus DOM geometry, not a similarity score.

## Composition

| Region | Reference estimate | Actual final |
|---|---|---|
| Sidebar / topbar |268 /56px |268 /56px, accepted shell |
| Header |y56–144 |y56–144 |
| Four KPI |y144–240 |y144–238 |
| Five tabs |y254–295 |y252–292 |
| Workspace |y308–926 |y302–910,608px high |
| Bill list |x280,width485 |x285,width480.797 |
| Payment |x775,width530 |x775.797,width528.516 |
| Insights |x1320,width343 |x1314.312,width348.672 |

Reference estimates are manual; [actual geometry](../../evidence/ui-05-v3/2026-11-16/after/geometry.json). Existing empty generic AP shell becomes functional three-column workspace with corresponding visual hierarchy, green tabs, KPI/cards/table/selection, payment evidence/allocation, quality ring/due-soon/discount/risk/tips. First/review screenshots remain. Initial review corrected tab/action gradients, compact evidence and payment rows. Full browser review found action clipping at1600/1440; reduced scoped identity/meta/note spacing and verified both summary and actions visible without overlap. Mobile/tablet stack with local table scrolling, no body overflow at tested widths.

## Intentional differences

- Original five rows/163m replace mockup1256/17.35b. Current85m/overdue53m use explicit synthetic due dates;25m source conflict remains unclassified. No invented deltas/threshold badges or actual unapplied450m. Dashboard aggregate5.18b remains separate.
- Original OP-000789/PT Supplier XYZ120m replaces mockup vendor. Default40+35+45=120m, remainder0, ratio100% is a browser allocation scenario. Mockup97.4% portfolio completion is not supported. Neither zero remainder nor Bank Matched/Holding payment makes subsidiary AP Paid.
- Settled+25m contradiction is retained/ineligible; earlier cutoff filters synthetic source dates without reconstructing historical outstanding/status. Due-soon shows two bills85m rather than invented17vendors/2.18b.
- No real payment PDFs, bank account or SAP evidence invented. Discount savings, duplicates and holding clearing unknown; risk panel explicitly describes missing checks and known source conflict. Review/import/evidence/export stay disabled; local draft visibly browser-only.
- Code-native accepted logo/lighthouse/skyline/icons/system font retained; no exact brand/raster/portrait copy. Truthful labels and compact metadata differ from mockup. Cutoff occupies free wide-desktop tab-row space and reflows below at smaller widths. Inner panels scroll to additional guide/history content.

## Verification

**71 PHPUnit tests/1043 assertions PASS; final browser80 PASS/0 FAIL with19 screenshots.** [PHPUnit](../../evidence/ui-05-v3/2026-11-16/phpunit.txt), [JUnit](../../evidence/ui-05-v3/2026-11-16/phpunit.xml), [browser results](../../evidence/ui-05-v3/2026-11-16/after/browser-results.json), [delivery audit](../../evidence/ui-05-v3/2026-11-16/delivery-validation.json). Before/first/review7/7 are smoke checks only. Failed initial regression/mount and extended18/10 and78/2 runs retained; see [manual](ui-05-ap.md) for causes/corrections and coverage limits. Final four accepted-page fresh desktop PNG SHA-256 equal baseline, plus original source/reference/migration/evidence hash preservation checks.

| State | Actual screenshot |
|---|---|
| Before / final | [Before](../../evidence/ui-05-v3/2026-11-16/before/05-ap-1672x941.png), [Final1672×941](../../evidence/ui-05-v3/2026-11-16/after/05-ap-1672x941.png) |
| Invalid / cutoff | [Amount error](../../evidence/ui-05-v3/2026-11-16/after/06-invalid-allocation.png), [Outside cutoff](../../evidence/ui-05-v3/2026-11-16/after/07-cutoff-allocation-error.png) |
| Vendor / conflict | [No candidate](../../evidence/ui-05-v3/2026-11-16/after/08-other-vendor-no-payment.png), [Conflict25m](../../evidence/ui-05-v3/2026-11-16/after/09-source-conflict.png) |
| Search / due-soon | [Empty](../../evidence/ui-05-v3/2026-11-16/after/10-empty-search.png), [Due-soon](../../evidence/ui-05-v3/2026-11-16/after/12-due-soon-filter.png) |
| Tabs | [Outgoing](../../evidence/ui-05-v3/2026-11-16/after/11-outgoing-payment.png), [Credit](../../evidence/ui-05-v3/2026-11-16/after/12-credit-memo-unavailable.png), [Aging/GL](../../evidence/ui-05-v3/2026-11-16/after/13-aging-gl-unavailable.png) |
| GET failure | [Error/retry](../../evidence/ui-05-v3/2026-11-16/after/14-request-error.png) |
| Responsive | [1600](../../evidence/ui-05-v3/2026-11-16/after/15-ap-1600.png), [1440](../../evidence/ui-05-v3/2026-11-16/after/15-ap-1440.png), [1024](../../evidence/ui-05-v3/2026-11-16/after/15-ap-1024.png), [390](../../evidence/ui-05-v3/2026-11-16/after/15-ap-390.png) |
| Preserved pages | [Dashboard](../../evidence/ui-05-v3/2026-11-16/after/01-dashboard-preserved-1672x941.png), [Statements](../../evidence/ui-05-v3/2026-11-16/after/02-statements-preserved-1672x941.png), [Bank](../../evidence/ui-05-v3/2026-11-16/after/03-bank-preserved-1672x941.png), [AR](../../evidence/ui-05-v3/2026-11-16/after/04-ar-preserved-1672x941.png) |

Own QA identity/processes cleaned; user services untouched. No live SAP, production authorization/settlement engine, exact pixel match, WCAG or load-test completion claim. UI-05 awaits user visual review before UI-06. Business Phase2/8 remains gated separately.

Final delivery audit:21 PASS/0 FAIL. The first audit reported one missing relative link to its own not-yet-written delivery-validation.json; retained as delivery-validation-initial.json. After generation, all links and checks pass. No application/test guard was relaxed.
