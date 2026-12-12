> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Report Center & Dynamic Roles  -  delivery CR A-E

17 November 2026. Written authority: user **"jalankan A-E"**, superseding prior design-only gate. Scope/ownership/acceptance/rollback recorded before coding in [execution](report-center-rbac-execution.md). Phase11/12/Production remain outside approval. Status: **CR_REPORT_CENTER_RBAC_LOCAL_DELIVERY_READY_FOR_REVIEW**. A-E completed locally; real-data UAT remains outside local verification.

## Before / after

| Area | Before | Implemented |
|---|---|---|
| A  -  Laporan | Legacy Dashboard operational, eight related tabs, global all-module report rights, CSV | One sidebar Laporan, six permitted report tabs, scoped module adapters, company/source/account/BP/currency/date/status filters, four KPIs, evidence/drill-down,10row detail/history pagination and immutable MGMTCR1 snapshots |
| B  -  Admin | Existing RBAC, five tabs, no role metadata editor | Seven tabs; custom label/description/revision, search, menu/action matrix with eight action categories, effective access/readiness, no stale cache, all own net-new rights/scope blocked, original last-Admin/system-role protections retained |
| C  -  Approval | Hard coded financial policy and three actors | Additional company/type/environment/currency/amount policy; draft version  -  independent publication  -  typed per-company binding; immutable published definitions/steps/bindings, gap/overlap fail, in-flight records frozen; original evidence/financial/three-actor controls still run |
| D  -  Export | Private legacy CSV | Native XLSX workbook, readable local-font PDF, print view, provenance/hash, fresh permission before read and after generation, no-store, injection/remote renderer guards, real loading/error/success feedback |
| E  -  Evidence | Historical Phase10 results | New isolated positive/negative tests, full regression, native Chrome journeys/screenshots/download bytes, audit/schema/source checks, manual/ERD/dictionary/changed-file/handover |

Same Laravel/Blade/MySQL/local CSS/JS; no auth/backend/framework replacement. No new matching or financial formulas. Minimal owning-workflow hooks only for restrictive approval binding/enforcement; WC reporting date bounds explicitly Jakarta, matching existing financial-report calendar. Legacy encrypted MGMT10.1 captures retain all-module authorization/hash/CSV. No automatic financial-role/user/company grants. Configuration Admin remains separate from finance.

[Changed files and ownership](report-center-rbac-changed-files.md), [implemented contracts/ERD/dictionary](report-center-rbac-architecture.md), [menu-first manual](../guides/user-manual-report-center-roles.md), [offline visual comparison](../../evidence/cr-reports-rbac/2026-11-17/comparison.html).

## Schema / account impact

Two additive migrations000013/14 applied on guarded loopback3307 local/Testing. Each has17 migration records; original15 migration file hashes unchanged. Role metadata + report kind/schema metadata and four policy tables only; old captured payloads and business evidence retained. Runtime privileges SELECT/INSERT/UPDATE/DELETE only; no DDL privileges. No fresh/reset/truncate/drop populated evidence. Published policy corrections use new versions; rollback retains captured/approval/audit history and restores only owned source deltas after merge review.

Report catalog installer appends13 scoped permission metadata entries without syncing role/user/company grants. Existing user1 retains system_admin and zero finance-approval company grants. Local financial tables remain empty; actual existing source/company/account setup from other tasks is preserved. QA data is only guarded Testing, retired active actors/roles/company grants and own8883/Chrome stopped; immutable history intentionally retained.

## Final validation

Baseline executed311tests/3620assertions PASS. Focused report/export21tests/145assertions PASS; additional real two-company funding binding/export check1test/12assertions PASS. These runs overlap final suite and must not be added to it. Serial integration repair43tests/1135assertions PASS after nullable manual-source fix and adapting seven old visual expectations to enabled global picker. **Final full suite361tests/4103assertions PASS,0errors/0failures/0skips,376.65seconds**, including28 new CR cases (27new report/policy tests plus1manual-statement policy regression) and concurrent BankGL/GlobalSource additions. [JUnit final-serial.xml](../../evidence/cr-reports-rbac/2026-11-17/final-serial.xml).

**Final browser shipped64PASS/0FAIL with30PNG**, six reports, seven Admin tabs, native metadata confirmation, independent draft/publication, sidebar/partial navigation, context retention, capture, actual downloaded PK/XLSX and PDF bytes, print,1672/1440/1024/390, bank-only role, denied AR/legacy/export,419 missingCSRF, empty Production honest, no remote requests/JS exceptions. Each owns its fixtures/processes. Final scoped metadata textarea/fieldset polish is included in shipped captures. [Raw browser result](../../evidence/cr-reports-rbac/2026-11-17/browser/shipped/browser-results.json).

Composer strict validate/platform successful; locked audit reports no vulnerability advisories. Dompdf ~3.1.6, no advisory bypass. Initial malformed Windows caret constraint tried vulnerable3.1.0 and Composer blocked it; corrected constraint, documented in composer-attempts.json. Syntax31owned PHP files pass; all31Pint style checks pass. Logs retained under evidence.

Source was not byte-frozen across concurrent sessions. Five CR files received whitespace-only formatting with identical PHP token hashes; global overview/bootstrap/test edits were preserved. [Suite drift](../../evidence/cr-reports-rbac/2026-11-17/suite-serial-stability.json), [format token proof](../../evidence/cr-reports-rbac/2026-11-17/format-token-equivalence.json). Fresh current GlobalSourceTest **11tests/144assertions PASS** after full suite covers the post-suite contextual403 integration at that checkpoint. Concurrent owner may continue changing the shared picker; final source inventory records that drift, without claiming a frozen shared head. This overlaps full suite; totals are not additive. No CR financial/security logic changed during the successful serial suite. Both final audit chains valid;17migration/schema,0activeQA company/grants, runtimeCRUD only.

### Design test matrix coverage

| Design ID | Evidence |
|---|---|
| T01 - 03 | ReportCenterRbacTest: hidden menu, bank-only route403/audit, foreign scope/legacy deny, view/export separation; browser64checks |
| T04 | Fresh DB permissions/role metadata revision and revoke; revoked-during-generation returns403/no private bytes; no queued file/cache introduced |
| T05 | Real source forgery/peer company revoke, WC funding capture members; old namespace/currency/source evidence negatives retained |
| T06 | Self read/company/indirect permission negatives; original SecurityPhase02/Admin tests last Admin/system-role/concurrency retained |
| T07 | ApprovalPolicyCrTest plus real statement/budget/two-company funding tests; three independent actors, independent publisher, gap/band select, old cases, immutable SQL guards, required-role revoke |
| T08 | Signed role/publication/binding/capture/export actions, denied attempts, metadata revision and audit-chain checks; original audit negative suite retained |
| T09 | Historical replay after source deactivation; conflicting kind/filter/currency denied; MGMT10.1 whole-profile protection; original WC/Bank/AR/AP doublecount/cutoff/reserve tests |
| T10 | Malformed/oversized scope bound, historical cutoff HTTP regression, Jakarta day boundary; real pending/error/success/duplicate prevention, pagination and empty state |
| T11 | Actual OOXML ZIP/DOM typed numbers/exact huge decimals/formula neutralization; PDF parser/plaintext/escaped remote/script inputs; post-generation revoke, no-store; WC proposal section print/export |
| T12 | Desktop/tablet/mobile screenshots and no body overflow; source hashes and comparison show concurrent shared picker differences explicitly |
| T13 | Full361/4103PASS,0skip; synthetic Http::preventStrayRequests and no SAP business mutations; source/schema guards, no live verification claim |

Worker TTL tests are inapplicable to new exports: export is bounded synchronous memory/private temp creation, not a queued public file. No untested queued worker is claimed. Privileged export still reauthorizes on each generation. Full OCR/negative regression retained rather than skipped.

## Visual review / findings corrected

Reused mint/forest shell, white rounded cards/shadows, tabs, compact filters/tables, readable headings and scoped responsive CSS from accepted FAROS design. New mockups were approved prior to implementation. Runtime shows real scoped evidence and missing values rather than mockup amounts.

Full regression first pass349tests found24 failures:13 statement/manual-source (fixed by preserving null SAP namespace with original controls), seven obsolete disabled-picker/fixture chrome assertions (adapted to enabled CSRF picker and actual JSON fixture context without weakening security/financial assertions), four cross-process fake-storage collisions (serial rerun43tests passed). Final suite uses a unique TEST_TOKEN only to isolate Laravel fake storage paths; same guarded Testing DB and all tests remain. Raw failure outputs retain counts with ephemeral QA CSRF tokens redacted.

Initial native export/Blade integration uncovered vendor_path helper and mixed full/short @php compilation issues; fixed before passing focused tests. Subsequent row-label polish had an extra closing parenthesis, caught by browser/PHP lint and corrected. Full journey reproduced historical cut-off validation redirect (period_end default today while selected cutoff older); default now follows selected cutoff and has an HTTP regression. KPI default SIMULASI badge replaced with Scope for real report workspace. Metadata fieldset/textarea got scoped premium styling after visual review. Early failed/interrupted browser artifacts retained; first result file was reused by standalone navigation diagnostic and is identified as such, never counted as full journey.

Six preserved preview screenshots are not byte-identical to Phase10: synthetic actor chrome and concurrent global-source picker/shared shell changed. Financial preview templates/data not redesigned by CR. [Exact SHA comparison](../../evidence/cr-reports-rbac/2026-11-17/preview-comparison.json). Other sessions' SAP/Bank GL/intake/Global Source work remains; [source-preservation.json](../../evidence/cr-reports-rbac/2026-11-17/source-preservation.json) separates ownership and records cross-session edits. A delta-based formatter also touched five concurrent PHP files; only formatting/import changes, functionality retained. Do not wholesale restore shared files from source-before backup.

## Audit coverage

Role label/description/permissions/activation/assignment and company grants remain authenticated atomic changes with before/after, actor/request ID/timestamp and sanitized result. Policy draft/publication/binding each signed; creation binding failure rolls back financial create and persists rejection. Transition owners retain original denial audit. Report workspace view/rejection, captured immutable hash/member/profile, export requested/exported/refused audited. No password/token/SAP credentials in evidence, UI or audit metadata.

## Limits / next permitted work

SAP financial-data verification, Gmail OAuth consent, scanner/worker/scheduler and real-user UAT remain outside CR certification. Any connection metadata/setup completed in separate workstreams does not make these synthetic financial tests live evidence. No SAP business posting, no Production deployment or Phase11/12 work. No FX/eliminations/statutory consolidation or global closing approval. Exact BP/control filters, selected-scope totals and unknown propagation; filtering detail status does not shrink totals. Report Center WC excludes provisional override and reuses existing scenario behavior.

Bounded calculations precede10row display slicing; not claiming SQL aggregate/100k scale performance. Source/account options max100, detail calculation10000, Excel2000 and PDF500 rows; export refuses whole oversized report without silent truncation. Funding section counts toward export limits. Native PDF/template uses local fonts only. New grants require legitimate authorized Admin; an Admin increasing own rights or publishing own draft needs an independent real Admin, never a QA/fake approver.

Start review through sidebar Laporan and Otorisasi & Audit; use manual to configure legitimate report role and Company Access. Current account/grants deliberately preserved. Next phase remains gated to user's next written instruction.
