> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AP parity with current AR — authorized implementation

User explicitly requests AP analysis, calculations and UI equivalent to the current AR. This authorizes sequential audit, implementation, focused tests and local Testing verification, without another scope gate. No production deployment or SAP business writes.

## Audit and ownership

| Component | Current behavior | Decision / impact |
|---|---|---|
| ApReconciliation / DocumentSettlement | Existing AP invoices, outgoing payments, credits, IR and immutable approved settlement | REUSE; retain legacy behavior, add AP source-verification subclass |
| AR portfolio / recommendations / dates / decimal / projection | Validated native balance, installment aging, ranking and bounded read algorithms | REUSE calculation algorithms; AP-specific orchestration and labels |
| AR signed analysis/results/claims/tasks | AR-only physical namespace and historical evidence | NO CHANGE; additive equivalent AP sidecars, never store AP in AR tables |
| AR premium workspace and CSS | Current six KPI/progress/aging/filter/list/detail/four bottom panels | Reuse existing CSS/assets; equivalent AP views with supplier/outgoing labels |
| AP legacy holding flow | Existing holding payment workflow | NO CHANGE; retain accessible holding tab and original routes |
| SAP sync / bounded selection | Period and AR open-item collection | EXTEND SAFELY with AP mode, AP down payments and exact AP dependencies; preserve AR mode |
| Bank activity-window guard | Dependency lower bound is not GL activity coverage | Extend to AP mode; preserve Bank policy, reference waiver and financial history |
| ReconciliationWorkflow | Approval/snapshot/SoD publisher | Extend only for AP attribution claims with existing approval policy |
| Working Capital | Existing AP evidence and approved budget flow | Retain source evidence and prevent already-paid proposal from becoming future outflow twice; contractual due schedule is not approved forecast |

Ownership: new ApAnalysis/Automation/Workspace/SourceGraph/Recommendations/Readiness/Proposals/Exceptions and AP model/job/view/test files; shared SapClient/SapSync/SapActivityWindow, PortfolioView projection, routes/config/WorkspaceController/ReconciliationWorkflow and direct cash-planning guard only when needed. Preserve AR monetary services/views, original migrations, security grants, UAT and existing finance. Capture preimages and hashes before runtime edits.

## Acceptance and validation

AP PurchaseInvoices(18), VendorPayments(46), PurchaseCreditNotes(19), PurchaseDownPayments(204), journals and available IR use exact identities plus company/source/environment/CompanyDB/currency/customer namespace (supplier for AP). Automatically analyze native links and verified full/partial/multiple applications. Unproven historical balances/cancellation/DP/FX remain unknown, never zero. Separate current extracted invoice portfolio from strict historical settlement. No amount-only automatic settlement, duplicate payment, cross-source allocation or approval bypass.

Provide six actual-data KPI, five aging buckets, overdue/due-today/due-soon, supplier priorities and four-week contractual payment schedule; searchable server pagination and filters, candidates with score explanation, immutable history, exception assignment/evidence/review, guarded local allocation proposals, Bank trace and report readiness. Keep legacy holding accessible. UI matches current AR structure/responsive behavior and branding, with AP language. Verify AP monetary/security negatives, AR source/results regression, Bank activity-window/approval and direct WC integration. Technical tests do not certify business UAT, 13 real companies or missing SAP reports.

## Rollback / schema / evidence

One additive AP sidecar migration; original tables and migrations retained. Empty AP schema can roll back; populated history refuses deletion. Disable AP workspace/automation first and drain own jobs; restore only owned current-hash-matching source deltas. Retain AP/AR signed history, source snapshots, allocations, audit and Bank activity-window guards while extended snapshots exist. Never reset databases or reverse existing approval.

Evidence under docs/evidence/ap-parity/2026-11-22: preimages, SHA manifest, actual analysis counts/basis, test logs, browser screenshots, audit verification and delivery. No PASS until executed. Historical/source coverage and 12 missing company configurations remain explicit external limits. SAP strictly GET for business; only original Login/Logout session exceptions.
