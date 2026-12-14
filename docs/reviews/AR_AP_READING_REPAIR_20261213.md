# AR/AP reading and reconciliation audit ? 13 December 2026

Authorized by user: examine discrepancy/unmatched and review detail, recover correctly readable invoice amounts, expose cancellation status and exclude cancelled documents from matching, investigate native SAP outstanding/due dates, apply equivalent repairs to AR and AP. Existing business phase unchanged.

Impact: AR/AP dashboard, invoice/payment lists, matching detail, exception/review, outstanding/aging and directly shared portfolio/report/dashboard consumers. Verify matching allocation, cutoff, cancellation, double-counting, namespace, permission and immutable-evidence negatives. No unrelated sweep. SAP read-only; never modify captured rows/history, allocations or approvals. Unknown must remain unknown when evidence is actually insufficient.

Planned ownership: ArAnalysis/ApAnalysis calculation orchestration; shared document header/cancellation reader if necessary; ArPortfolio/ApPortfolio native extraction; scoped AR/AP workspace and Blade status/KPI/details; directly related tests/scripts. Freeze exact preimages before each runtime change; preserve concurrent work. Inspect source contracts before changing the financial settlement engine.

Acceptance: explain actual reason populations using authenticated retained source; distinguish readable native header fields and extraction-time balances from historical settlement proof; truthful nullable subtotal and date basis; cancelled/cancellation documents remain visible with SAP status but no matching candidates/proposals, and no fake matched/approval; AR/AP parity; source/currency/cutoff/permissions and financial negatives retained. Focused automated and native browser evidence; remaining missing SAP evidence stated accurately, never fabricated.

Rollback: reverse owned contextual hunks only after comparing current hashes. Keep pre-existing dirty work, immutable snapshots/results/audits and finance state. New code requires fresh signed analysis through existing queue, never in-place historical result edits. No schema changes planned; baseline35 migration files.

Audit/relationships: authenticated snapshot ? document header/settlement and native portfolio ? signed analysis results ? workspace/report views. Existing source/analysis/view audits preserved; engineering delivery recorded separately. No business approval granted by maintenance.

Delivered14December2026 WIB. No new business phase or deployment gate opened.

Findings and resulting behavior:
1. A payment capacity exception previously discarded an entire control-account result. SMA AR2754/AP1163invoices appeared discrepant and thousands lost their amount/due fields. Read-only analysis now quarantines invalid payment applications on related targets; unaffected invoices continue through the original exact decimal calculation. Default financial prepare remains strict. Conflicting/cancelled proposal targets are denied server-side; no arbitrary rounding tolerance or released capacity.
2. Matching read only Cancelled=tYES; csCancellation records often have no Cancelled boolean. Both cancellation forms now remain visible with native document status and EXCLUDED matching status, no candidate/application/source-graph processing, separate counts and active denominator. Earlier-cutoff cancellation effects remain unknown; native exclusion does not certify historical zero.
3. Native invoice header amount/due date was coupled to historical source settlement. New source_header separates them, labels drawn/net amounts, and preserves nullable historical balance/gross basis. Exact source capacity comparisons and native unknown reasons are visible in detail.
4. A closed exactly-paid drawn invoice was supported for AP but not AR; closed negative native totals and structurally verified open single-instalment drawn invoices were also unnecessarily unknown. Shared native contracts now recognize them without subtracting advances again or reconstructing historical gross settlement. Missing/conflicting/multiple-instalment contracts and open negative balances remain guarded.
5. PMI AR exceeded the16MiB retained projection and module-wide journal count limits. Unused invoice item base lines/journal narrative are omitted only after full raw authentication; complete monetary siblings remain. Relevant control/partner/native partitions preserve the original resource limits. Payment application lookup and same-partner candidate pools are indexed in memory; allocation/score rules unchanged.
6. AR KPI now exposes qualified known subtotals like AP. Current and historical bases remain explicit; missing historical due dates, day-zero/DueSoon boundaries and cancellation unknowns stay conservative. Cancel detail no longer claims a scan was performed.

Actual completed authenticated IDR analyses, snapshot/cutoff12December2026:

| Source | Module | Source Matched | Waiting evidence | Discrepancy held | Cancel excluded | Native outstanding |
|---|---|---:|---:|---:|---:|---:|
| SMA#2 | AR |2252|537|89|32|2533420577.6700|
| SMA#2 | AP |672|468|5|120|897825198.6200|
| PMI#3 | AR |2576|2791|6|142|10761242453.8800|
| PMI#3 | AP |723|849|24|230|8275089702.2200|

All four scopes: native unknown balances0, unknown aging balances0, control-wide failures0. Worker durations94.54/53.68/175.79/117.34seconds respectively, including full source authentication/publication. Normal AR projection11,953,614bytes(SMA)/15,506,336bytes(PMI), below16,777,216; recorded native CLI peaks245,366,784/320,864,256bytes. These are retained local measurements, not Production/multi-user p95 certification.

124 held invoices relate to61unique payments. Native instrument cash and control journal are checked separately; for example a payment may fit journal capacity yet exceed instrument cash. Minor differences may require native rounding/write-off/IR evidence and are not proof SAP books are wrong. No discrepancy grand total duplicates a multi-invoice payment.1026unmatched payments are active, source-verified positive unapplied balances; no invoice relationship is invented. Full technical DocEntry review: [discrepancy/unmatched report](AR_AP_DISCREPANCIES_20261213.md).

Validation: 202unique latest focused cases/1445assertions PASS;29native authenticated Chromium checks PASS across AR/AP dashboards, native amount/due, partial/unknown KPI, discrepancy details, disabled invalid/cancel actions, matched/review separation, unmatched cash, outstanding, aging, desktop/mobile overflow, GET-only menu work and no finance case/claim mutation. Testing fixture identities retired. Current desktop conflict and mobile cancel captures visually reviewed. PHP syntax checks and12Blade compilations recorded. Reverse contextual runtime patch checked separately.

Failure provenance is retained: initial165case run had one shared Testing audit-stream lock timeout, a time-dependent fixture aging bucket, and an old narrative equality assertion loaded before its update. Both portfolio fixture clocks are now explicit; every monetary sibling and full calculation equivalence remain asserted. Final66case/468assertion follow-up passed. One later native browser login timed out during concurrent Testing work; final normal login uses the protected AR intended URL and all29checks passed. Earlier preflight/interrupted attempts remain documented; no fabricated pass or relaxed business negative.

Preservation:14source/finance/security table fingerprints unchanged through all four analysis refreshes; only new signed analysis/results/audit/queue lifecycle records intended. No SAP request introduced, SAP business write, financial approval, allocation, budget or permission mutation. All692excluded documents were checked to have no applications/candidates/source graph. Existing35migrations; no owned schema change or ERD relationship change. Canonical UAT untouched. Native source totals are invoice-snapshot scope, not a certified whole customer/vendor ledger or external SAP report.

Owned runtime files (31):
- `faros-app/app/Services/Reconciliation/ArAnalysis.php`
- `faros-app/app/Services/Reconciliation/ApAnalysis.php`
- `faros-app/app/Services/Reconciliation/ArPortfolio.php`
- `faros-app/app/Services/Reconciliation/ArRecommendations.php`
- `faros-app/app/Services/Reconciliation/ArWorkspace.php`
- `faros-app/app/Services/Reconciliation/ApWorkspace.php`
- `faros-app/app/Services/Reconciliation/ArReadiness.php`
- `faros-app/app/Services/Reconciliation/ApReadiness.php`
- `faros-app/app/Services/Reconciliation/DashboardDocumentPortfolio.php`
- `faros-app/app/Http/Controllers/ArWorkspaceController.php`
- `faros-app/app/Http/Controllers/ApWorkspaceController.php`
- `faros-app/resources/views/workspace/pages/ar-workspace.blade.php`
- `faros-app/resources/views/workspace/pages/ar-invoice-table.blade.php`
- `faros-app/resources/views/workspace/pages/ar-detail-facts.blade.php`
- `faros-app/resources/views/workspace/pages/ar-detail.blade.php`
- `faros-app/resources/views/workspace/pages/ar-detail-actions.blade.php`
- `faros-app/resources/views/workspace/pages/ap-workspace.blade.php`
- `faros-app/resources/views/workspace/pages/ap-invoice-table.blade.php`
- `faros-app/resources/views/workspace/pages/ap-detail-facts.blade.php`
- `faros-app/resources/views/workspace/pages/ap-detail.blade.php`
- `faros-app/resources/views/workspace/pages/ap-detail-actions.blade.php`
- `faros-app/app/Services/Reconciliation/DocumentSettlement.php`
- `faros-app/app/Services/Reconciliation/ArProposals.php`
- `faros-app/app/Services/Reconciliation/ApProposals.php`
- `faros-app/app/Services/Reconciliation/FinancialEvidenceProjection.php`
- `faros-app/app/Services/Reconciliation/SnapshotEvidence.php`
- `faros-app/app/Services/Reconciliation/DocumentEvidenceScope.php`
- `faros-app/resources/views/workspace/pages/dashboard-document-portfolio.blade.php`
- `faros-app/app/Support/OperationMessage.php`
- `faros-app/app/Services/Reconciliation/DocumentSourceFacts.php`
- `faros-app/resources/views/workspace/pages/document-reading-conflicts.blade.php`

Support/test/script hashes are in the evidence manifest. Concurrent AR matched-approval config/service/tests are not owned. Shared ar-detail-actions rollback contains only three cancellation edits and retains that feature's added footer. Preserve all other dirty work. No claim is made that this task enabled automatic financial approval.

Guide: [AR/AP reading and review](../guides/AR_AP_READING_AND_REVIEW.md). Relationship diagram and signed payload dictionary: [architecture](../architecture/AR_AP_READING_AND_CANCELLATION.md). Evidence/preimages/patches/JUnit/browser captures: `docs/evidence/ar-ap-reading/2026-12-13/`. Request started13December; final local verification14December WIB. Source snapshots remain12December, not live today. Roll back owned hunks only and allow fresh signed analysis under the restored code; never delete or modify immutable source/results/finance/audit history.

Engineering audit: `18ad5fe6-4941-4a4f-a533-6354a07ecf67` authenticated; manifest SHA256 `9d01cb25fff51b94537de07c8ddfddf81ab2f5a0d7d864baedfbcc85f0c34548`. Local maintenance evidence only, not finance approval. Existing mixed encoding in the shared handover was preserved byte-for-byte while appending this delivery.

