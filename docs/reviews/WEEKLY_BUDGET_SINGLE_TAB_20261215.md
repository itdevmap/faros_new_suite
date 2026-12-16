# Weekly budget single planning tab - 15 December 2026

Scope before coding: remove Working Capital top-level Rencana AR, Rencana AP and Forecast tabs, retaining Budget Mingguan as the only planning tab. Keep Ringkasan, Saldo Cut-off, Funding Holding, Budget vs Actual and Laporan. Consolidate invoice selection, non-AP costs and projection within Budget Mingguan; AR/AP use a type selector, not replacement navigation tabs. Old GET links open the unified budget preserving selected type/scope. No data, financial calculation, workflow/approval, ACL, SAP, schema or worker changes.

Ownership: focused config/faros Working Capital tabs; WorkspaceController legacy-tab normalization; WeeklyWorkspaceController invoice-kind validation/catalog and return URL; weekly-workspace/editor/invoices/forecast Blade; focused WeeklyWorkspace/WeeklyInvoiceSearch expectations and one test file if needed. No unrelated Bank currency/auth/startup dirty files may be overwritten. Existing38 migrations inspected Ran. Canonical budget design,08/09 reference images, synthetic fixture and mint tokens reviewed; user's explicit removal supersedes earlier separate-tab UI requirement only.

Acceptance: six top-level tabs with Budget active throughout; no AR/AP/Forecast inner tabs; all three financial components remain available, original autosave/save-before-navigation and search/paging retain both AR/AP selections; original review/approval/revision and role/source/currency/over-allocation negatives pass. Old links retain scoped intent. Budget-only readers without AR/AP rights can still view permitted budget data without exposing catalog invoices. GET creates no finance. Technical screenshots/testing are distinct from business UAT.

Rollback: reverse only owned hunks using independent preimages and hash/patch verification. Preserve all populated budgets, snapshots, audit and unrelated dirty work. No migration or data rollback. Deliver guide, focused evidence, audit and handover; this is authorized maintenance within the current phase.

## Delivered behavior and focused verification

Six navigation tabs remain. Budget Mingguan contains one shared editor and draft state, a GET invoice-type selector, the existing read-only search/paging list, non-AP expenses and the original projection component. Existing JavaScript saves dirty/pending drafts before type-form navigation, retaining both AR and AP in one payload. No JavaScript or finance engine modifications were needed. Save responses use the canonical budget tab and preserve invoice type. Legacy GET labels are normalized before existing tab validation. Catalog permission checks prevent a new invoice-reader permission dependency from blocking otherwise permitted budget-only readers; they receive an explicit catalog-access explanation. Existing plan-content permission checks remain.

```mermaid
flowchart LR
    Legacy[Old AR/AP/Forecast GET links] --> Budget[Budget Mingguan]
    Budget --> Type[AR or AP invoice type selector]
    Type --> Search[Original scoped catalog and search]
    Search --> Draft[One original budget draft]
    Costs[Non-AP expenses] --> Draft
    Draft --> Workflow[Original review / approval / revision]
    Draft --> Projection[Original projection on same page]
```

No new table, relationship or data dictionary entry; current38 migrations Ran unchanged. Existing CashWorkflow/CashSnapshot/source/account/audit relationships and monetary/approval algorithms are reused. Old fixture/design references with nine tabs are historical; the latest explicit user instruction governs this UI consolidation.

Latest focused verification:5controller/navigation tests99assertions and8existing WorkingCapitalV3 preview/security tests255assertions PASS (13tests354assertions total). Native Chrome41checks PASS at1440/390: six tabs, removed labels, one editor, AR/AP selection, expense controls, projection, nested-form and page overflow checks; mocked draft requests verify save-before-kind-navigation and preservation of AR+AP+expense in one payload. Desktop/mobile screenshots reviewed. Browser capture uses synthetic Testing Blade and isolated controller boundary fixtures; no actual finance POST or SAP request. Financial services were not replaced in runtime; test stubs isolate the changed UI/controller contract and are not claimed to certify financial calculations/business UAT. No canonical UAT update.

An initial existing full WeeklyWorkspace/WeeklyInvoiceSearch invocation was interrupted before a completed testcase because its original full evidence setup was expensive against126483retained Testing audit events. It is not counted as a pass. Focus narrowed to changed controller/navigation/security contracts plus existing preview tests. Initial focused fixture issues (global count under changed source scope, missing cutoff presentation keys and incomplete denied-POST fields) were corrected; initial browser selector quoting was corrected. Retained failed/interrupted evidence is distinguished from completed latest results.

Scope covered Working Capital Budget, Saldo Cut-off, Funding Holding, Budget vs Actual, preview navigation/access and old links. Ringkasan/Laporan navigation uses the shared canonical config; no unrelated Bank/AR/AP source engine sweep, role/permission grant, data mutation, financial approval, worker restart, SAP call/write or external deployment. User guide:docs/guides/WEEKLY_BUDGET_SINGLE_TAB.md. Rollback only owned source hunks; all existing budgets/snapshots stay in place. Existing phase unchanged and authorized maintenance complete.

## Signed completion

Authenticated engineering audit 6a731314-750b-432b-bdd1-653dea95d896 binds manifest dcce01b7bd62f92de36d5081c669ccf8ebc5a873fb8bccfc83d0a93fbe16be83. Owned8runtime/test files are enumerated in delivery-manifest.json. Correct independent preimages and owned.patch pass reverse application checks. No outstanding implementation approval is required for this authorized maintenance.
