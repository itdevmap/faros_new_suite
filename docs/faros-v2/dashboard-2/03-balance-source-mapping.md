# Source mapping and provenance

All runtime paths below are in `faros-app/`.

| Value | Existing source / verifier |
|---|---|
| Company/account scope | AccessControl company grants; active Company and BankAccount; applied GlobalSourceContext |
| Verified bank closing | BankStatement + ApprovedStatementSnapshot; StatementEvidence validation; SnapshotEvidence hash; authenticated statement.snapshot_completed audit and identical namespace/balances/source checksum/rows |
| Provisional closing | Latest source no later than cut-off with successful canonical source validation, but older closing date or no authenticated approval snapshot |
| GL balance | BankBalanceOverview, BankGlOpeningEvidence and signed existing SAP snapshot/journal projection; CompanyDB/source/environment/native-currency mapping |
| Difference | Exact cut-off verified bank minus exact-date GL, only unambiguous account/COA mapping |
| Last sync | Selected published SapSnapshot.captured_at (UTC stored; header converts to WIB), not login time or source test time |
| Pending finalization | Existing BankMonitoringProjection verifies transaction states for the selected month; MATCHED and workflow != FINALIZED |
| Trend | Six monthly cut-offs including selected date, same statement evidence verifier; missing points stay null |

Statement candidates are selected in SQL by latest closing date per account/currency at each displayed date. Original encrypted rows are loaded only for those candidates. Approved snapshots are restricted to selected original IDs. Conflicting same-date validated statements with different balances are withheld for review. No incoming/outgoing payment or invoice is added to a closing balance.

GL uses the published snapshot's existing full projection and sums only journals through the requested balance date. Snapshot cut-off may be later than bank comparison date; it is shown on account detail. No later journal is included in an earlier closing. A provisional bank amount cannot produce a Bank–GL difference.

No new tables or relationship changes. Display cache is derived, disposable and never used for finance approval.

```mermaid
flowchart LR
  G[Current user grants and global scope] --> R[Dashboard 2 read model]
  A[Company / bank account / source] --> R
  S[Statement import + parse + approved snapshot] --> V[Canonical validation and signed proof]
  V --> R
  P[Published SAP snapshot + GL opening evidence] --> B[Existing BankBalanceOverview]
  B --> R
  M[Verified bank matching state] --> R
  R --> C[Encrypted version-bound display cache]
  C --> U[Scoped UI / private CSV / drill-down]
```
