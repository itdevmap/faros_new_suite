> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_SOURCE_AUTOMATION_20261121 -->
21 November 2026: source automation supersedes older limitations concerning mandatory AR LinkDate and routine manual reanalysis. Canonical current [design](../../reviews/ar-source-automation-design-20261121.md), [user guide](../../guides/ar-source-automation.md) and execution/evidence in docs/evidence/ar-source-automation/2026-11-21. Standard original SAP payment applications use posting date when optional Poland-specific LinkDate is null/absent; explicit later dates retain cut-off. Target-control journal capacity and global payment cash are checked separately. Native IP/CM/ARDP/JE/known-IR source graph is automatic; same-customer JE preview is bounded at10 with signed count/truncation. ArAutomation queues authorized idempotent cached-source analysis after compatible sync or on missing/stale AR analysis; AR sync includes DownPayments. WAITING_SOURCE is system data work, distinct from human NEEDS_REVIEW and proved DISCREPANCY. Monetary unknowns remain unknown, unsupported gross/net DP contracts are not guessed, SAP business writes remain prohibited. Current delivery/test results are recorded separately; older historical counts below are not the new acceptance result.
<!-- /AR_SOURCE_AUTOMATION_20261121 -->

# Focused validation and acceptance boundaries

Phase B implementation record - 19 November 2026.

Changed menu: Rekonsiliasi AR. Direct impact only: AP/shared DocumentSettlement, SAP projection/source isolation, Bank document trace, approval/audit/permissions, Working Capital invoice eligibility and existing AR report readers. No unrelated full-application sweep.

Executed results and attempts are recorded in document 15 and machine-readable evidence. Coverage includes full/partial/multiple source allocations, many-to-many edges, unapplied capacity unknown, credit memo source evidence, duplicate/malformed instruments, wrong customer/currency/cancellation, ambiguous/truncated candidates, historical cut-off and aging boundaries, claim reuse/tamper/release/idempotency, independent approval/snapshot, held/stale exceptions, source/code/queued namespace integrity, private search, nine native journeys and responsive geometry. Direct dependency tests retain existing negative guards.

Technical fixtures/native browser tests use isolated Testing DB, real middleware/login/actions and explicitly synthetic data. They are not actual SAP business UAT. Tests execute serially with Testing browser/fixture workloads to avoid shared Storage fake/data races. Owned synthetic companies/users/grants are retired, signed history is retained.

The reference image supplies composition, not fixture amounts or test acceptance. Native screenshots at 1672/1440/1100/768/390 verify layout and visible financial semantics. They do not establish pixel identity or live accounting correctness. Actual source profiling uses cached evidence and records any ordinary view audit writes, with financial case/allocation counts compared before/after.

External acceptance remains BLOCKED_EVIDENCE for complete historical opening/IR, BLOCKED_CONTRACT for drawn DP and unsupported tax/FX/multi-base variants, BLOCKED_CONFIGURATION for thirteen real companies. No live SAP correction/receipt follow-up or all-company business UAT is fabricated. Any unexecuted load/attachment/live scenario is explicitly identified in the final coverage report. Canonical UAT JSON/Markdown are unchanged.


## Requested 27-scenario fixture map

PASS below means an executed technical fixture/negative, not actual SAP business acceptance. Exact methods and latest provenance are in test-summary.json.

| # | Scenario / expected result | Technical evidence / boundary |
|---|---|---|
| 1 | Fully paid: source open=0; current PaidToDate ignored | ArPhase07 actual_payment_evidence; new native source attribution |
| 2 | Partial: exact open if proven; otherwise null | ArPhase07 complete_ledger_capacity / partial_remainder |
| 3 | One invoice, several payments: each edge once | ArRecommendations source group; native 60k+140k |
| 4 | One payment, several invoices: preserve total capacity | ArPhase07 one_payment_multiple_invoices |
| 5 | Many-to-many: four distinct edges sum 300k | ArWorkspaceV2 many_to_many_source_edges |
| 6 | Unapplied: known receipt reserved as review only, not SAP settlement | ArWorkspaceV2 ambiguous_unapplied_group; open remains200k |
| 7 | Credit memo: no duplicate payment/automatic-IR credit | ArPhase07 credit_memo_and_direct_payment; recommendation credit evidence |
| 8 | Down Payment: unsupported contract quarantined | ApPhase08 drawn_downpayment shared exposure negative PASS; positive draw contract BLOCKED |
| 9 | Duplicate: reject repeated identity/application/claim; investigate possible competing payments | SapPhase03 duplicate rows; ArPhase07 duplicate application; AR ambiguous proposal |
| 10 | Wrong customer: cannot settle/allocate | ArPhase07 wrong_bp; recommendation customer filter |
| 11 | Wrong invoice: no false edge or reservation | ArWorkspaceV2 wrong_invoice_and_duplicate_edges; wrong-invoice-edges.xml |
| 12 | Currency: native/FC preserved; mismatches rejected | ArPhase07 foreign_currency; recommendation currency filter |
| 13 | SAP already closed/reconciled: do not duplicate source settlement | ArPhase07 paid-status ignored / credit automatic IR not counted twice; no claim of exhaustive live IR |
| 14 | Canceled/reversed: no fabricated paid/open balance | ArPhase07 cancelled_unknown / cut-off negatives |
| 15 | No payment: known open remains Unmatched | Native36 unmatched fixture rows; customer-filter unit |
| 16 | Ambiguous: NEEDS_REVIEW, no automatic matching | ArWorkspaceV2 ambiguous_unapplied_group |
| 17 | Historical cut-off: future payment/link/update not applied backward | ArPhase07 future_payment / future_update / source freshness tests |
| 18 | Aging: due-date boundaries, missing date unknown | ArRecommendations aging boundaries; Due Soon integration |
| 19 | Concurrent allocation: exactly one wins | Two real PHP-process race; source capacity tests |
| 20 | Approval: maker/reviewer/approver independent | Native35 checks and backend transition tests |
| 21 | Snapshot: signed and immutable, historical unknown retained | ArWorkspaceV2 SQL trigger; ArPhase07 approved immutable results |
| 22 | Multi-company isolation: no foreign source/data access | GlobalSource11 tests / scoped model guards;13real sources BLOCKED_CONFIGURATION |
| 23 | Bank integration: source link rights; no extra cash leg | BankMultipleAllocation and new Bank AR link negative |
| 24 | Working Capital: no duplicate future receipt / original arithmetic | WorkingCapitalIntegrity6 tests; new unapplied proposal guard |
| 25 | SAP read-only: all business mutations denied | SapPhase03 exact_read_only_policy and pinning negatives |
| 26 | UI comparison: five responsive widths; native actions | Browser12 images/geometry; no pixel-identity/live UAT claim |
| 27 | Existing directly dependent modules preserved | AP/Holding/Bank/approval/source/WC/report focused regression |

The PHP fixture traits and test methods contain explicit source rows and expected amounts/statuses. Screenshot figures are not used as runtime fixture totals. Performance limits and unexecuted live scenarios are listed in document15.

Additional source-quality negative: an invoice/payment without a classifiable native currency leaves final open/unapplied totals unknown and emits an explicit coverage issue, even when no selected-currency rows can be indexed. Known currency subtotals are not silently promoted to a company total.
