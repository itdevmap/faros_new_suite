> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-04 — visual comparison and verification

Target [04-ar-reconciliation-premium.png](../../ui-reference/04-ar-reconciliation-premium.png),1672×941. Before/first/review/final actual Chrome captures use same viewport/deviceScaleFactor1/reduced motion. [Side-by-side / opacity overlay](../../evidence/ui-04-v3/2026-11-16/comparison.html) compares reference/final and original shell/final. Visual inspection plus DOM geometry, not an automated similarity score.

## Composition and refinements

| Region | Reference estimate | Final implementation |
|---|---|---|
| Sidebar / topbar |268 /56px | Accepted V3 shell268 /56px |
| Header |y56,88px |y56,88px |
| Four KPI |y144 to239 |y144 to238 |
| Five tabs |y253 to292 |y252 to292 |
| Workspace |y302 to910 |y302 to910,608px high |
| Invoice |about x280,width482 |x285,width480.797px |
| Payment |about x774,width512 |x775.797,width510.172px |
| Insight |about x1295,width368 |x1295.969,width367.031px |

Reference coordinates manually estimated; actual final geometry in [geometry.json](../../evidence/ui-04-v3/2026-11-16/after/geometry.json). Initial capture had tall payment/evidence/table and insight sections, placing actions below the reference fold. Reduced inherited line-height/padding, made evidence chips compact, tightened allocation/aging rows, and reused actual user SVG rather than a placeholder glyph. First/review captures remain. Complete review73/73 passed, but visual1440×900 review found action clipping and KPI badge overlap. Scoped compact desktop allocation/summary rows and hiding decorative KPI badges at narrower widths corrected those; added two browser assertions for1600/1440 action visibility. Shared accepted page assets unchanged.

## Intentional visual / data differences

- Five original rows instead of1248 invented invoices. Raw subset152m is visibly separate from Dashboard8.42b aggregate and mockup24.68b. Current25m/overdue95m use synthetic due dates,32m source conflict unclassified. Actual unapplied unavailable, not mockup385m or scenario20m.
- Source Settled+32m contradiction is preserved and flagged, not zeroed or allocated. Due dates are synthetic metadata and cutoff is a local display/eligibility control; historical outstanding/status is not reconstructed. No verified cutoff or live SAP source claimed.
- IP-00045875m/PT ABC from existing fixture replaces mockup customer/payment. Initial25m+30m=55m leaves20m. Ring73.3% is actual scenario ratio, not mockup96.8% confidence. Zero remainder does not settle invoice. Two available overdue customers shown, not fabricated top5.
- Credit memo, SAP evidence, actual GL, approval/export remain unavailable/disabled; missing values not zero. Local draft clearly browser-only. No payment evidence PDFs or fake posting/approval.
- Accepted V3 code-native logo/lighthouse/city/icons/system font retained; not exact reference raster/portrait. Compact labels, conflict row, extra unknown-aging bucket and explicit disclosure add truthful content. Cutoff occupies free tab-row space on wide desktop and moves below tabs at smaller widths.
- Tablet reflows two columns then stacked list/payment with insight below; mobile stacks all panels and scrolls allocation table locally. Expanded details/history may require inner scrolling. No horizontal body overflow at tested widths, no100% pixel-identical claim.

## Results and evidence

**64 PHPUnit tests/816 assertions PASS; final browser75 PASS/0 FAIL with17 screenshots.** [PHPUnit execution](../../evidence/ui-04-v3/2026-11-16/phpunit.txt), [JUnit](../../evidence/ui-04-v3/2026-11-16/phpunit.xml), [browser results](../../evidence/ui-04-v3/2026-11-16/after/browser-results.json). Before6/6 with4 screenshots, first/review6/6 each, complete-review73/73 retained. Browser helper's initial short smoke run did not execute newly added checks because the block was under the baseline branch; placement corrected before the complete executed73/75 runs. No false complete-suite claim from the six-check smoke results.

See [manual](ui-04-ar.md) for coverage/limits. Browser guards test local presentation, not a production allocation engine or authorization implementation. All original negative auth/source/testing DB/no-schema/no-SAP/no-mutation guards retained. QA own identity/processes cleanup confirmed. Source hash audit and approved-page screenshots preserve Dashboard/Statements/Bank; no migrations changed.

| State | Actual screenshot |
|---|---|
| Before / final | [Before shell](../../evidence/ui-04-v3/2026-11-16/before/04-ar-1672x941.png), [Final1672×941](../../evidence/ui-04-v3/2026-11-16/after/04-ar-1672x941.png) |
| Allocation / cutoff errors | [Invalid amount](../../evidence/ui-04-v3/2026-11-16/after/05-invalid-allocation.png), [Future invoice](../../evidence/ui-04-v3/2026-11-16/after/06-cutoff-allocation-error.png) |
| Customer / conflict | [No candidate](../../evidence/ui-04-v3/2026-11-16/after/07-other-customer-no-payment.png), [Source conflict](../../evidence/ui-04-v3/2026-11-16/after/08-source-conflict.png) |
| Empty | [Search](../../evidence/ui-04-v3/2026-11-16/after/09-empty-search.png) |
| Tabs | [Payment](../../evidence/ui-04-v3/2026-11-16/after/10-incoming-payment.png), [Credit memo](../../evidence/ui-04-v3/2026-11-16/after/11-credit-memo-unavailable.png), [Aging/GL](../../evidence/ui-04-v3/2026-11-16/after/12-aging-gl-unavailable.png) |
| GET failure | [Error/retry](../../evidence/ui-04-v3/2026-11-16/after/13-request-error.png) |
| Responsive | [1600](../../evidence/ui-04-v3/2026-11-16/after/14-ar-1600.png), [1440](../../evidence/ui-04-v3/2026-11-16/after/14-ar-1440.png), [1024](../../evidence/ui-04-v3/2026-11-16/after/14-ar-1024.png), [390](../../evidence/ui-04-v3/2026-11-16/after/14-ar-390.png) |
| Preserved accepted pages | [Dashboard](../../evidence/ui-04-v3/2026-11-16/after/01-dashboard-preserved-1672x941.png), [Statements](../../evidence/ui-04-v3/2026-11-16/after/02-statements-preserved-1672x941.png), [Bank](../../evidence/ui-04-v3/2026-11-16/after/03-bank-preserved-1672x941.png) |

All three accepted-page fresh desktop before/final PNG SHA-256 are equal. Final source inventory, exact owned diff, secrets/artifact checks and evidence hashes are under the UI-04 evidence directory. UI-04 awaits human visual approval; UI-05 AP and backend Phase2/7 remain gated.

Further short-desktop review: an intermediate sticky action experiment masked the bottom of the summary at1440; removed in final. A stricter non-overlap check exposed1600 outside the initial compact media range (attempt-compact74 PASS/1 FAIL retained), so the compact range now covers1251–1671px. Both summary and actions must be visible. Chrome also produced a transient partial repaint after resize; QA now waits for fonts/layout and compositor frames before capture. No timer changes application processing state or masks an application failure.

Font/frame waits alone did not consistently prevent headless Chrome partial repaint on sequential resize (review-paint captures retained). Final responsive captures navigate a fresh authenticated AR document at each chosen viewport and wait for actual mount/document readiness before screenshot; all interaction/navigation assertions still run earlier. The three accepted-page preservation captures remain in the same fresh desktop conditions as baseline.

Final capture readiness also verifies the old document marker disappeared after same-route navigation; waiting for an old data-ready node alone was insufficient. Final1600/1440 captures visually inspected with complete paint, summary/actions visible. The transient Statements hash mismatch from an intermediate paint run is retained as delivery-validation-paint.json; final three accepted-page PNG hashes equal baseline.
