> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-06 — visual comparison and verification

Target [V3image06](../../ui-reference/06-working-capital-premium.png),1672×941. Canonical [mint/budget image08](../../../assets/ui/08-working-capital-weekly-budget-light-green.png) and [detail image09](../../../assets/ui/09-working-capital-budget-detail-light-green.png) also reviewed. [Offline side-by-side/opacity overlay](../../evidence/ui-06-v3/2026-11-16/comparison.html) compares target/final and original shell/final. Actual Chrome captures deviceScaleFactor1/reduced motion; visual inspection plus DOM geometry, not pixel similarity scoring.

## Composition and corrections

| Region | Main reference estimate | Final actual |
|---|---|---|
| Sidebar / topbar |268 /56px |268 /56px accepted shell |
| Header |y56–142 |y56–144 |
| Four KPI |y142–241 |y144–238 |
| Nine tabs |y254–295 |y252–292 |
| Filter/source context |In header/panel |Explicit34px row, y292–326 |
| Weekly table |x282,y306,width993,height261 |x285,y326,width1002.453,height270 |
| Main lower chart |x282,y577,width522 |x285,y606,width530.844,height301 |
| Accounts/funding stack |x814,y577,width461 |x825.844,y606,width461.594 |
| Right insights |x1285,y306,width379,height618 |x1298.453,y326,width364.547,height581 |

Manual reference estimates; [actual geometry](../../evidence/ui-06-v3/2026-11-16/after/geometry.json). Empty generic shell becomes reference composition with functional table, selected row, charts, card/status hierarchy and links. Additional context row preserves legible company/week/source/as-of boundaries. First screenshot showed clipped W50, account subtotal and tall insight rows. Reduced inherited line-height/padding, tightened insight, adjusted grid/table/chart proportions. All five week rows fit. Stronger short-desktop checks then found funding subtotal margins insufficient at1600/1440: compact range extended through1671, header/table spacing reduced without sticky overlays or smaller monetary font. Both account/funding subtotal checks pass.

A headless Chrome1600 capture had transient partial repaint despite fresh document/font/frame readiness. Retained in review-paint. Final QA brings page forward, discards a capture to flush compositor and waits frames before saving; no application state/CSS/timed completion changed. Responsive documents still fresh with old-document marker clearance. Final images visually inspected; before/final accepted-page hash checks retained.

## Intentional differences

- Source8.45b cutoff/1.2b AR/1.6b AP/8.05b ending replace mockup36.42b/24.68b/17.35b/43.75b; no invented growth percentages or safety badges. Weekly fixture W46–50 dates are ISO correct, unlike illustrative date/week inconsistencies in old images.
- Only W46 actual exists. W47 in progress/W48+ future remain unavailable, not mockup future realizations. Missing actual bars omitted. Coverage20%=one of five fixture weeks, not93.2% matching/completion. AP variance sign follows documented budget−actual; positive is not automatically favorable performance.
- Original500m Draft W48 funding excluded; not mockup approved3.5b or total9.5b. Minimum reserve/free cash/shortfall/cash funding operational unknown, no claim all projections safe.
- Four source accounts/three fixture companies, not13-company operational data. PMO VERIFIED is fixture status only; B provisional null+last-known and C missing retained. Consolidated partial known8.45b is explicitly not total; group opening/forecast unavailable. No invented bank account numbers/invalid-master row or budget distribution.
- Nine canonical tabs retained; browser budget form separate from unchanged baseline/plans/actual/forecast. Approval/reforecast/evidence/transfer/export disabled. No fake live SAP, PDF, job progress or approved audit. Source Approved/Review locked as examples.
- Accepted code-native logo/lighthouse/skyline/system font/icons reused. Tablet/mobile stack; wide tables/tabs scroll locally. Narrow desktop uses compact rows and local table scrolling. Inner panels may scroll to additional notes; principal week rows and subtotals visible at tested desktop sizes. No exact raster/portrait copy.

## Evidence

**79 PHPUnit tests/1406 assertions PASS; final browser98 PASS/0 FAIL,25 screenshots.** [PHPUnit](../../evidence/ui-06-v3/2026-11-16/phpunit.txt), [JUnit](../../evidence/ui-06-v3/2026-11-16/phpunit.xml), [browser results](../../evidence/ui-06-v3/2026-11-16/after/browser-results.json), [final audit](../../evidence/ui-06-v3/2026-11-16/delivery-validation.json). Baseline/first/review8/8 smoke only. Completed92/0, stricter96/2 and97/1, plus98/0 paint review retained. Sanitized legacy foundation empty-wording failure and Chrome setup readiness failure retained; no raw HTML/CSRF in failure evidence. See [manual](ui-06-working-capital.md) for12 deliverables/coverage/limits.

| State | Actual screenshot |
|---|---|
| Before / final | [Before shell](../../evidence/ui-06-v3/2026-11-16/before/06-working-capital-1672x941.png), [Final](../../evidence/ui-06-v3/2026-11-16/after/06-working-capital-1672x941.png) |
| Budget | [Approved locked](../../evidence/ui-06-v3/2026-11-16/after/07-approved-baseline-locked.png), [Invalid](../../evidence/ui-06-v3/2026-11-16/after/08-invalid-budget.png), [Browser scenario](../../evidence/ui-06-v3/2026-11-16/after/09-budget-scenario-saved.png) |
| Cut-off | [Provisional opt-in](../../evidence/ui-06-v3/2026-11-16/after/10-provisional-opt-in.png), [Missing](../../evidence/ui-06-v3/2026-11-16/after/11-missing-cutoff.png), [Incomplete group](../../evidence/ui-06-v3/2026-11-16/after/12-group-incomplete.png) |
| Plans | [AR](../../evidence/ui-06-v3/2026-11-16/after/13-ar-plan.png), [Empty](../../evidence/ui-06-v3/2026-11-16/after/14-empty-plan.png), [AP](../../evidence/ui-06-v3/2026-11-16/after/15-ap-plan.png) |
| Remaining tabs | [Forecast](../../evidence/ui-06-v3/2026-11-16/after/16-forecast.png), [Funding](../../evidence/ui-06-v3/2026-11-16/after/17-funding-draft.png), [Budget vs Actual](../../evidence/ui-06-v3/2026-11-16/after/18-budget-vs-actual.png), [Report unavailable](../../evidence/ui-06-v3/2026-11-16/after/19-report-unavailable.png) |
| GET failure | [Error/retry](../../evidence/ui-06-v3/2026-11-16/after/20-request-error.png) |
| Responsive | [1600](../../evidence/ui-06-v3/2026-11-16/after/21-wc-1600.png), [1440](../../evidence/ui-06-v3/2026-11-16/after/21-wc-1440.png), [1024](../../evidence/ui-06-v3/2026-11-16/after/21-wc-1024.png), [390](../../evidence/ui-06-v3/2026-11-16/after/21-wc-390.png), [Budget390](../../evidence/ui-06-v3/2026-11-16/after/22-budget-390.png) |
| Preserved pages | [Dashboard](../../evidence/ui-06-v3/2026-11-16/after/01-dashboard-preserved-1672x941.png), [Statements](../../evidence/ui-06-v3/2026-11-16/after/02-statements-preserved-1672x941.png), [Bank](../../evidence/ui-06-v3/2026-11-16/after/03-bank-preserved-1672x941.png), [AR](../../evidence/ui-06-v3/2026-11-16/after/04-ar-preserved-1672x941.png), [AP](../../evidence/ui-06-v3/2026-11-16/after/05-ap-preserved-1672x941.png) |

Five accepted-page fresh desktop PNG SHA-256 equal baseline; original sources/fixtures/references/migrations/old evidence preserved by inventory audit. QA own identity/processes cleaned; user services untouched. No verified SAP/finance engine/production RBAC, exact pixel match, WCAG or load-test claim. UI-06 awaits human review before UI-07 SAP; business Phase2/9 separately gated.

Final source/artifact audit:22 PASS/0 FAIL;11 owned existing files changed,11 scoped new sources/docs, no source removals. Offline comparison has9 local links/images, all resolved. No source fixture, accepted page asset, migration, reference or historical evidence change.
