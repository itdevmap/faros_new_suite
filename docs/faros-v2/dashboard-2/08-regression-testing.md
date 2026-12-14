# Verification evidence

Tests run on isolated `faros_phase01_testing`, with transaction rollback and synthetic finance evidence. Local actual inspection uses read-only source engines plus display cache/audit writes; never finance mutations. HTTP guards reject stray SAP requests.

Initial new-feature suite: 7 tests / 55 assertions PASS (`tests.xml`). Targeted render/pending rerun passed; initial scale fixture failed on a duplicate synthetic credential_reference. It was corrected to use SapRegistry with a unique synthetic reference, without changing runtime validation. Corrected 13-company/61-account case: 1 test / 8 assertions PASS (`tests-scale-final.xml`). Earlier error evidence is retained and not counted as a pass.

Final combined/new and related regression run: `tests-delivery.xml`; any targeted final corrections are recorded separately. Test coverage: verified exact bank and same-date GL; no finance/SAP writes; older bank is provisional; missing remains null; shared COA does not duplicate GL; source/environment/currency isolation; unauthorized scope/date/sort; authenticated page, export, global source return and conflict guard; cold display deferral; dynamic 13 companies/61 accounts. Existing canonical Dashboard and Bank/AR/AP/WC page tests cover the shared-shell impact. Actual business UAT and external SAP sync are not certified by these tests.

Other existing engines and routes are unchanged; no new live sync or financial approval regression is initiated. Snapshot/approval safety is covered through canonical proof reuse, immutable history and no-finance-write assertions. SAP safety is covered by Http::assertNothingSent plus no SapClient/SapSync mutation in the added code. No permission or approval policy is relaxed.

Visual results: `visual-checks.json` (1672/768/390 and local expansion controls). No new canonical UAT IDs or revisions are assigned from engineering checks.

## Final outcome

Latest unique outcomes: **19 tests / 402 assertions PASS**, merged by class/method with exact XML provenance in `test-summary.json`. The original combined run retained one obsolete positive Working Capital view expectation. Its test-only contract was updated to explicitly require the already-delivered weekly view/marker for operational planning tabs and the original canonical view for preview/summary/report. HTTP success, page markers, absence of old JS module, unknown future fixture actual and no-SAP assertions remain. No WC runtime or finance guard changed. Corrected contract and original dashboard async/corrupt-cache/worker-required regressions pass (`tests-regression-final.xml`). New current-weekly/SAP navigation test passes separately. Final new-page deferral test also passes with the older Dashboard async flag disabled (`tests-async-final.xml`), proving this page cannot silently fall back to heavy synchronous navigation in Production defaults.

Final visual checks at 1672/768/390: all PASS for four KPIs, account detail expansion, source illustration, no page overflow, desktop content outside sidebar, and complete untrimmed KPI amounts. Initial mobile clipping was found by actual inspection and corrected before final captures.

Delivery-helper provenance: the first completion attempt expected an audit model, while AuditTrailService.append returns the signed event ID string. The helper was corrected to authenticate that ID and reuse any same-manifest event. The initial signed event and `delivery-manifest-initial.json` are retained; no financial mutation or feature-test failure resulted. Final authenticated completion is in completion.json.
