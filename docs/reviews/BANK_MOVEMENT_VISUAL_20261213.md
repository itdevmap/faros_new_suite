# Bank movement detail visual maintenance ? 13 December 2026

Authorized scope: user requested a more elegant all-account Bank?GL movement detail card. Active business phase unchanged.

Ownership: only the detail article in `bank-movement-overview.blade.php` and its scoped selectors in `public/css/bank-summary.css`; new task-specific scripts/evidence/docs. Preserve the summary calculation article, service logic, concurrent Dashboard/Reports work and all dirty baseline files.

Impact: Bank operational shared summary across Matching, Bank-to-GL and related Bank tabs, including asynchronous summary replacement. No other menu, filter, permission, amount, route, JavaScript or business status changes.

Acceptance: light mint tokens; clear account / amount / currency-period hierarchy; four / two / one columns according to container width; accessible full-panel drill-through and keyboard focus; no horizontal overflow at 320/390px or zoom-equivalent widths; unknown and shared-COA reasons stay visible and unlinked. Exact account, statement, snapshot, environment and cutoff drill-through retained. Focused existing arithmetic negatives plus real Blade/browser rendering checks; technical evidence does not certify live SAP or business UAT.

Rollback: reverse only this task?s contextual patch after checking current hashes. Preimages are comparison evidence, never restore whole files over concurrent work. No database/schema/migration change (35 migration files before edit); no data rollback or worker restart.

Relationship: existing authorized movement_overview ? shared Blade detail ? same Bank-to-GL GET route. No ERD/data dictionary change. Existing bank.workspace_viewed audit remains; delivery evidence will record file hashes and verification. No finance/SAP mutation.

Delivered: stronger heading and neutral scope badge, mint-bordered account panels, prominent tabular amounts, readable secondary periods, subtle drill-through arrows and separated information footer. No sign-dependent approval color or new business status. Full panel retains data-premium-nav and exact original scoped URL. Four normal account panels fit fully on mobile; long lists remain scrollable.

Validation:
- Existing `BankMovementGroupsTest`: 3 tests / 11 assertions PASS (opposite offsets, period/currency separation, missing/shared-COA exclusions, all-unknown remains unknown).
- Three real Blade renders with application CSS: zero database queries and HTTP requests.
- 18 native Chromium component checks PASS: exact original amounts/zero/negative sign/period/footer/upper total article and URL equality; accessible full-panel links and visible keyboard focus; 1366/1126/768/683/390/320px plus 420px container on wide screen; no page/card horizontal overflow; all four normal panels fully visible on phone; unknown unlinked, shared-COA reason preserved, escaped bank name and large currency values fit; async summary DOM replacement retains layout/links.
- Visually inspected `after-1126.png` and final `after-390.png`.
- Reverse contextual runtime patch checked successfully. Existing CSS asset filemtime version delivers the update on refresh; no worker restart needed.

Provenance/limitations: current real Blade rendered with retained masked 12 December authorized read evidence matching the screenshot. Synthetic edge cases are isolated HTML only. No authenticated browser navigation, live SAP, external Production deployment or business UAT claim. No financial fixtures inserted or financial state changed; canonical UAT untouched. Browser checks validate route parameters without issuing drill-through requests.

Owned runtime files: `faros-app/resources/views/workspace/pages/bank-movement-overview.blade.php` (detail article only), `faros-app/public/css/bank-summary.css` (detail selectors only). Supporting scripts: `scripts/bank-movement-visual-{render.php,browser.py,audit.php}`. Documentation: this review; appended guide BANK_GL_ANALYSIS, architecture BANK_SUMMARY_CARDS and HANDOVER_LOG. Evidence `docs/evidence/bank-movement-visual/2026-12-13/` includes preimages, owned-file hashes, contextual patches, JUnit, browser/render JSON and before/after screenshots.

```mermaid
flowchart LR
  Evidence[Existing authorized movement_overview] --> Detail[Shared Bank detail Blade]
  Detail --> Panels[Mint responsive account panels]
  Panels --> Route[Unchanged account + statement + snapshot + cutoff Bank-to-GL GET]
```

Audit coverage: existing bank.workspace_viewed unchanged. Authenticated local engineering delivery event `4b9d3058-c3fb-4616-a710-36f5a38d18ab`; manifest SHA256 `b12e635c77fc42ec395439529e3588358a051d63583dc3081662f4863663f5e7`. This records UI maintenance, never finance approval. No new business phase opened; user already authorized this reversible maintenance.
