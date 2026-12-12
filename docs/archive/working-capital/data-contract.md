> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- SOURCE_SELECTION_CORRECTED_20261123 -->
23 November: effective GET scope must equal stored GlobalSourceContext. No automatic WC broadening. Explicit SAP selection restricts company, environment and source; deliberate FAROS/all-company selection permits consolidated reads under RBAC. Submit keeps the same namespace/revision guard. This supersedes historical automatic all-source GET notes.
<!-- /SOURCE_SELECTION_CORRECTED_20261123 -->

# Kontrak data workspace mingguan

Tidak ada migration baru, drop, rename atau perubahan struktur keuangan. DECIMAL menggunakan helper existing `App\Support\Decimal`/BCMath skala4; float hanya dipakai untuk koordinat chart, bukan nominal perhitungan. Tanggal bisnis Asia/Jakarta; audit UTC.

```mermaid
flowchart LR
 SAP[SAP read-only sync existing] --> Mirror[Signed SAP snapshot MySQL]
 Mirror --> Analyses[Native AR/AP analysis]
 Statement[Scan + parse + approval existing] --> Bank[Approved statement + canonical bank rows]
 Bank --> Cutoff[cutoff_plan]
 Analyses --> Plan[weekly_plan selections]
 Cutoff --> Plan
 Expense[Non-AP draft expense UUID] --> Plan
 Plan --> Frozen[Immutable approved cash_snapshot]
 Frozen --> A[holding_leg A: surplus to holding]
 A --> B[holding_leg B: holding to deficit]
 Frozen --> Actual[weekly_actual]
 Bank --> Match[Approved bank matching / transfer]
 Match --> Actual
 Actual --> Comparison[Approved Budget vs Actual + reports]
```

## Existing table reuse

- `cash_workflows`: namespace company/source/environment/CompanyDB/account/currency/cutoff/week/kind/revision/revision_of_id/maker/request hash; encrypted payload, HMAC, optimistic version, role-state history. Existing immutable-input and approved update/delete guards retained.
- `cash_snapshots`: approval actor/time and frozen original payload/input hash/result/HMAC. Approval cannot mutate the input or replace previous snapshot.
- `audit_events`: existing signed chain; cash.created, policy binding, cash.transitioned, cash.snapshot_completed, weekly encrypted comments, weekly workspace reads and exports. Text comments encrypted; no SAP credentials logged.
- Existing native `ar_document_results` / `ap_document_results`, signed analysis runs, original SAP snapshots and portfolio projections remain authoritative for open invoice metadata/outstanding. No new invoice table.
- Existing bank/statement/matching/transfer tables and private source evidence remain authoritative for actuals. No new reconciliation engine.

## Payload dictionary

| kind | Encrypted data fields | Result |
|---|---|---|
| weekly_plan | minimum_cash nullable, confirmed, selections[module,id,run_id,invoice_key,snapshot/source metadata,original,outstanding,amount,date,probability,priority,pic,note], expenses[id UUID,category,description,amount,date,priority,pic,note,non_ap], reason, source/account versions | opening proof, nominal AR/AP/expense, weighted AR separately, pre-funding, approved funding IDs/in/out, ending/reserve/free cash |
| cutoff_plan | proof status/balance/candidate/date/statement and source versions, reason | immutable approved cut-off planning authorization; does not replace statement evidence |
| holding_leg | leg contribution/distribution, source+target account/source/company versions, pool approved snapshot ID, mechanism/policy_reference,date,amount,reason | capacity, pool dependency, planning_only; bank/SAP not executed |
| weekly_actual | approved plan_snapshot_id, transaction_id, stable line_key, amount, server-derived actual_type, reason | verified matching snapshot references, transaction date/signed bank amount, category; source proof separate from approval |

Every endpoint authorizes fresh company/action rights. Cross-company funding authorizes both participants. Inputs are validated on server; stale form/source/master versions and idempotency conflicts fail. Native reservations retain max of latest draft and latest approved per slot; withdrawn/returned unapproved drafts release their unapproved reservation only. Account/source row locks serialize writes and approvals. Actual allocations enforce canonical cash capacity, native document linkage and funding capacity across approved plan revisions.

Routes: POST `/capital/weekly/save/{weekly_plan|cutoff_plan|holding_leg|weekly_actual}`, POST `/capital/weekly/cutoff`, POST `/capital/weekly/{uuid}/{submit|review|approve|return|withdraw}`, GET `/capital/weekly/snapshots/{uuid}/export?section=plan|funding|actual&format=print` (format optional). All retain existing auth, CSRF and global source revision guards. GET WC has effective multi-source read scope; stored session remains unchanged. New direct legacy `/capital/cases/funding` is rejected to enforce two-leg entry; historical service/snapshots/reports remain readable and related regression tests retain their old business invariants.

Limitations: no FX conversion, no actual reversal editor; funding revisions with existing approved distributions/actual are blocked, no automatic bank transfer/SAP posting. Full actual final state requires valid complete external evidence; tests/screenshot fixtures are not live SAP certification. Approved funding added after a frozen budget requires a new budget approval to enter its frozen forecast baseline.
