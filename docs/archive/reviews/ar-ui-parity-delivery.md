> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AR UI reference alignment — delivery

19 November 2026. Scope authorized by the user's instruction to finish stages autonomously and audit the AR screen against the supplied image. This is a presentation refinement of delivered Phase B, not a new SAP/finance phase or Production deployment. Execution scope, ownership and rollback were recorded before edits in [execution](ar-ui-parity-execution.md).

The desktop composition now follows the reference rectangles at 1672 × 941: six live KPI cards, progress/aging, filter/invoice/detail panels and four bottom cards. Nine journeys moved into a compact functional menu. Source completeness/period/analysis controls remain accessible in disclosures. Source status, matching and workflow remain distinct. The table has separate customer/date/due/value/outstanding/status/payment/score/action columns; advanced information remains in the detail/menu. Dashboard pagination defaults to eight; other journeys retain 15. Accepted sizes are 8/10/15/25/50. Footer page size uses the actual existing GET filter form; external action buttons submit the original protected POST forms.

| Reference rectangle, manually read from supplied PNG | Final browser rectangle x/y/w/h |
|---|---|
| Hero | 262 / 51 / 1405 / 66 |
| KPI row | 262 / 124 / 1405 / 85 |
| Progress/aging | 262 / 217 / 1405 / 117 |
| Filters | 262 / 343 / 257 / 398 |
| Invoice table | 521 / 343 / 755 / 398 |
| Detail | 1285 / 343 / 382 / 398 |
| Bottom panels | 262 / 750 / 1405 / 177 |

These selected rectangles coincide with the manually established reference targets. This is geometry/visual inspection, **not an automated whole-image pixel identity result**. Real text, values, permissions, source warnings, available candidate types and preserved SVG assets differ from the illustrative PNG. Existing logo/sidebar/lighthouse/skyline/fonts are retained. Unknown financial evidence is never replaced by example money, percentages or customer names. At smaller widths, responsive stacking/contained table scrolling applies instead of shrinking the reference image.

Changed runtime files: `resources/views/layouts/dashboard-v3.blade.php`, `workspace/global-source-picker.blade.php`, `workspace/pages/ar-workspace.blade.php`, `ar-detail.blade.php`, new `ar-invoice-table.blade.php`, `ar-detail-facts.blade.php`, `ar-detail-actions.blade.php`, `ar-pagination.blade.php`, `public/css/ar-workspace.css`, `app/Services/Reconciliation/ArWorkspace.php`, `app/Http/Controllers/ArWorkspaceController.php`, under `faros-app`. The two PHP changes only extend validated page sizes/default dashboard page size. Shared header/source label changes are conditional on enhanced AR. New focused test: `tests/Feature/ArUiParityTest.php`. Helpers: `scripts/ar-ui-parity-{browser.py,qa.py,audit.php}`. All exact hashes/deltas are in the evidence folder. No Git checkout/executable was available, so archives and SHA256 establish the baseline.

Impact scope: AR dashboard/list/detail/pagination/filter/navigation/private search/proposals/review/approval/exceptions, plus conditional shared Bank/AP shell smoke checks. No unrelated module sweep. No matching engine, financial aggregation formula, SAP client, source mapping, security catalog, policy, role or grant changed. Twenty existing Phase B application business files other than the two pagination files match the prior delivered source archive byte for byte.

Validation evidence is in `docs/evidence/ar-ui-parity/2026-11-19/`:

- `ar-workspace.xml`: 28 tests / 193 assertions, PASS. Signed evidence, unknown balances, source isolation, private search, allocations, cut-off, permissions, tasks, approval, Bank/WC safeguards.
- `ar-ui-parity.xml`: 2 tests / 16 assertions, PASS. New page sizes/negative validation, configuration-admin denial, pagination does not alter financial totals.
- `final-render.xml`: focused rerun of two existing render/due-soon tests / 17 assertions, PASS on final templates. Not counted again as unique tests. Total **30 unique backend tests / 209 assertions**.
- `browser-final-04/results.json`: **53 native Chrome checks PASS**, six viewports 1672/1440/1366/1100/768/390 plus tall full capture; row geometry, three desktop columns, fixed action footer, all nine journeys, server filters/8 and 15-row paging, native page-size 10, private search, assignment popover, period control, conditional Bank/AP shells, source attribution, three-actor approval, no double settlement, exception investigation/hold/correction, authenticated activity and no runtime JS exceptions. QA identity/grants retired, owned browser/server stopped. All browser finance mutations were synthetic Testing only.
- Earlier attempts retained, including tablet failure, the desktop container-rule collision and a test selector initially targeting the popover's close button. They are not presented as PASS. A later density refinement initially hid status labels from the visible browser text; final templates explicitly restore the SAP/workflow strip and matching label.
- `actual-before.png/json`: normal login succeeded but AR source SMA Testing returned 403. No account/grant alteration or access bypass. This is **BLOCKED actual-account AR visual verification**, not a successful live-source screenshot. Own session logged out; credentials remained in memory.
- `audit-local-before/after.json`, `audit-testing-after.json`, `invariants.json`: consistent read-only database/audit verification. Actual financial/source/schema counts and canonical UAT bytes unchanged. Ordinary login/source/read-denial audit events advance the real audit stream normally.

Migration impact: **none**, still 29 migrations/68 tables. Actual state remains 3 cases, 3 snapshots, 221 Bank allocations, zero AR claims/settlements/tasks or cash plans. One configured active source/company remains SMA Testing/version3. This UI change does not establish live coverage for 13 companies or complete the historical/IR/DP evidence contracts described in Phase B. Canonical UAT is not advanced by technical fixtures.

Data relationships remain:

```mermaid
flowchart LR
  Context[Authorized company/source/environment] --> Snapshot[Existing SAP snapshot and cut-off]
  Snapshot --> Analysis[Signed AR analysis and index]
  Analysis --> Page[Server filters and pagination]
  Page --> UI[AR dashboard and detail]
  UI --> Forms[Existing protected FAROS forms]
  Forms --> Claims[Claims / exception tasks / review]
  Claims --> Audit[Append-only audit and immutable approval snapshot]
```

No table/ERD changes. UI controls do not mutate SAP or infer SAP paid/reconciled from FAROS matching. Approval services recheck authorization/evidence/capacity; an enabled UI button is not financial authorization by itself.

Manual: [AR UI guide](../guides/ar-ui-parity.md). Latest screenshot: [1672 × 941](../../evidence/ar-ui-parity/2026-11-19/browser-final-04/ar-1672.png). Smaller screenshots and structured geometry are in the same browser evidence directory. Scope/testing deliverable is complete; actual-account access remains the specific external limitation above. User already approved autonomous implementation; no repeated phase permission request is needed.

Rollback: review `source-before.json`, `source-before.zip`, `source-after.json` and `owned-source.patch`. Restore only these owned presentation/pagination deltas after checking for later work; remove added partials only after no current callers remain. Never restore databases, erase approved history or audit evidence, reset credentials/roles, flush shared cache or rerun old Phase B generators over this work. CSS and Blade are served locally; business worker code did not change and workers were not restarted.
