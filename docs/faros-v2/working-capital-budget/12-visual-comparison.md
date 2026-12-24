# Visual comparison - final technical evidence

Opened master: `docs/ui-reference/FAROS Budget Mingguan Dashboard.png`, 1672 x 941, SHA256 dccdbe0c9423a02de4f0b948cfcfbd1da353c71ca8cac80e090179b57344f2fc. The final requested `.webp` was not found; it was not renamed or claimed read.

[Side-by-side comparison](../../evidence/weekly-budget-master/2026-12-17/visual-comparison.html) includes master, retained before, final actual, clearly labelled Testing fixture, receipt detail and editor. Before uses retained synthetic controller evidence; actual runtime data is not substituted by fixture amounts. Iterations corrected sidebar/header density, six-card row, table heading wraps/sticky actions, drawer/table scrolling, tab/date context and large-money font fitting.

| Tab | Final same-size screenshot | Comparison disposition |
|---|---|---|
| Ringkasan | ../../ui-reference/verification/ringkasan-actual.png | Existing summary preserved; no supplied final summary design |
| Saldo Cut-off | ../../ui-reference/verification/saldo-cut-off-actual.png | Existing source/approval controls retained |
| Budget Mingguan | ../../ui-reference/verification/budget-mingguan-actual.png | Master composition implemented; all companies, clickable values, right drawer, holding and lower charts |
| Funding Holding | ../../ui-reference/verification/funding-holding-actual.png | Existing two-leg forms and permissions retained |
| Budget vs Actual | ../../ui-reference/verification/budget-vs-actual-actual.png | Existing approved-baseline UI retained and receipt totals extended |
| Laporan | ../../ui-reference/verification/laporan-actual.png | Existing report UI preserved; no separate supplied final design |

Native Chrome: actual Blade 69/69 checks; Testing fixture interactions 67/67, including 1672 x 941, 768 and 390 widths. Fixture tests mock draft POST/navigation and do not constitute real financial commands. Actual HTML is private and CSRF-redacted; financial network actions are blocked during static capture. Tests verify no page overflow, company-specific drawers, correct AR/AP editing/account links, partial selection persistence, exact live totals and complete large amounts.

Remaining differences: original global FAROS brand/font/source controls retained; required six tabs differ from the illustration's extra projection tab; complete amounts/13-company data require scrolling; editor drawer widens for dense inputs. Actual scope has no weekly plans and one company without an account, so unavailable figures/charts stay unavailable instead of matching illustrative numbers. No pixel-perfect or signed-in business UAT claim.
