# Dashboard 2 read-only consolidation

The user-authorized additive workspace is separate from the existing Dashboard route/default. Canonical audit, reuse matrix, provenance diagram and calculation rules: [Dashboard 2 documentation](../faros-v2/dashboard-2/01-existing-dashboard-audit.md), [source mapping](../faros-v2/dashboard-2/03-balance-source-mapping.md), [calculation](../faros-v2/dashboard-2/04-consolidation-calculation.md).

No table/schema/relationship or financial workflow changes. BankBalanceConsolidation uses a consistent BankDisplayReadScope, existing source/approval/matching proof engines, SQL-selected latest statement candidates, native currency nullable subtotals and existing encrypted/version-bound DashboardDisplayProjection (separate bank_consolidation kind). Missing GL never suppresses independently valid bank evidence. Exact-cutoff balances and provisional older/unapproved closings remain separate. Shared COA cannot duplicate account GL; difference subtotal uses only comparable pairs and shows the paired bank/GL bases.

All new reads require current intersection of reports.view, bank.statement.view and bank.match.view; CSV additionally requires reports.export for every selected company. New route belongs to existing ApplyGlobalSource financial boundary. New source return destination is explicitly whitelisted. User/account/source/environment/CompanyDB isolation and original financial state/approval policy are retained. View/export/preparation/denial actions append existing signed audit events. SAP business API is not invoked.

Original financial/portfolio display behavior is retained; consolidation pending GL uses a short derived-cache TTL so availability can improve after its background projection completes. Display caches never authorize or supply a financial mutation. Detailed evidence/limitations and rollback are in the delivery report; static actual-view screenshots are not business UAT.

## Empty-screen refresh maintenance, 13 December 2026

The cold controller reads authorized active-account counts grouped by company and native currency, with the same company/source/environment boundary as the currency selector. Company names, account counts and the total active count are shown before monetary preparation completes. These are metadata, not verified bank balances; cold balances remain N/A and export/detail actions remain unavailable. No financial cache, proof validation, calculation, permission or schema contract changed.

The Dashboard 2 browser poller now allows 120 visible GET attempts at five-second intervals, replacing the earlier 30-attempt limit. The earlier window could end while the 480-second worker job was still preparing. A stopped or interrupted poll offers an explicit retry without submitting any finance action. READY, FAILED and WORKER_REQUIRED reload the authoritative server view; source changes, removed panels and active navigation stop old reads. Hidden tabs pause and resume. The budget is bounded and queued work may outlast it; retry/System worker status remains available.

Focused evidence and ownership: [loading repair](../reviews/DASHBOARD_2_LOADING_REPAIR_20261213.md). Relationship remains: authorized scope → account metadata SQL; existing signed evidence → managed worker → encrypted version-bound display → Dashboard 2. No new tables or relationships.

## Refresh availability maintenance � 14 December 2026

Consolidation keeps its encrypted, exact-current-scope last prepared result for up to24hours while requesting refresh after the original15second partial/900second complete expiry. The original timestamp and provisional/unknown classifications remain visible. This is display retention, never verified finance evidence. A FAILED refresh can retain that same result; changed scope/source/code/ACL/proof or age>24h cannot reuse it. Existing Dashboard1 rules remain.

The private no-store status GET returns status plus a SHA256 revision of the model, with no financial payload. The Blade records its revision. PREPARING/REFRESHING polling reloads when a changed partial result arrives, even if other GL rows remain pending; unchanged revisions keep polling within the existing bounded lifecycle. This closes the all-or-nothing browser refresh gap. Scope remains authorized before every read. No schema/relationship change: signed evidence -> current-scope prepared display -> revision-only status -> refreshed authorized page.

Focused review/evidence: ../reviews/DASHBOARD_2_AVAILABILITY_20261214.md.
