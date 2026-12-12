> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank-to-GL audit and correction — 22 November2026

User authorized audit, analysis, calculations and SAP matching repair. Scope/menu/rollback recorded before coding in BANK_GL_SCOPE_20261122.md. No owned migration, SAP transport/write, financial form submission, new matching engine, permission/source policy change or business UAT update.

## Existing architecture and findings

BankReconciliation already authenticates snapshot/source/COA/account/currency, approved original statement/scan/parse, canonical bank rows and immutable final allocations. Decimal arithmetic compares statement closing−opening with bank-account JE debit−credit. Payments/documents support JE matching and are not counted as extra cash. SmartBankMatching/BankCandidateGraph already search candidates and preserve ambiguity/capacity/reference policy/approval constraints. Historical GL closing is nullable unless complete first-journal coverage exists.

Actual retained source1/version3/SMA Testing snapshot a34a0cf2-8453-4c0a-b5e9-405a15e29026: header start1900 is a dependency bound, not complete journal history. Signed mode ar_open_items, requested period2026-09-01–11-18, period_journals_complete=true, journal_collection_checked=false, first_journal_date2020-04-29. Historical closing cannot be certified from this source. Account1 has approved October statement3d773bc9-9922-4ccb-a9ba-95a427a6fce7; account2 has no statement.

Defects/gaps: Bank-to-GL did not automatically calculate on entry; selecting an October statement while the source cut-off is18November forced a window error. Unrelated per-transaction candidate loading preceded comparison. Summary zero badge said Seimbang without qualifying net movement. No gross in/out, daily breakdown or final-allocation residual analysis was visible. Actual zero net conceals equal−Rp9.723.934 in/out differences; treating it as complete reconciliation would be wrong.

## Change and dependency matrix

| Component | Classification | Change / risk |
|---|---|---|
| BankReconciliation comparison/capacity/approval engine | REUSE | Same authenticated arithmetic and final allocation proofs; no owned engine change |
| BankWorkspaceProjection / SnapshotEvidence / SapActivityWindow | REUSE | Same encrypted immutable source membership/code/scope/expiry and activity coverage |
| BankGlAnalysis | ADD NEW read model | Authorized transaction, latest covered statement or explicit fail-closed identity, shared comparison, gross/daily arithmetic, canonical bank cardinality and amount check, current final residuals, authenticated matching/candidate gate reasons and same-JE offset explanation |
| BankReconciliationController | EXTEND SAFELY | Bank-to-GL branch skips unrelated selected candidate load; source cutoff remains distinct from actual statement end; validated bounded page controls and sanitized view-audit counts |
| Canonical and fallback Bank views | EXTEND SAFELY | Shared premium analysis partial and CSS,20row pages, real links/native GET selection |
| Bank summary card | EXTEND SAFELY | Neto seimbang and explicit missing GL closing proof; original movement calculation retained |
| AR/AP/Working Capital/financial reporting | NO CHANGE | Historical cash-cutoff guards retained; new display cannot certify closing or forecast |

```mermaid
flowchart LR
 U[Current user/source/account rights] --> S[Authenticated SAP publication and covered activity period]
 A[Approved statement and original file/scan/canonical rows] --> C[Shared BankReconciliation comparison]
 S --> C
 S --> P[Existing encrypted bank GL projection]
 P --> G[Gross and daily movements]
 A --> G
 F[Authenticated immutable final Bank allocations] --> R[Current bank/GL residuals]
 P --> R
 C --> V[Bank-to-GL premium read-only analysis]
 G --> V
 R --> V
 V --> M[Existing Matching drill-through]
```

This task makes no physical table/column/index/relationship change. The concurrent Matching latency task adds migration2026_11_22_120000_index_sap_snapshot_object_scan.php / sap_rows_snapshot_object_id and shared source-read/async changes; these are dependencies, not Bank-to-GL-owned changes. Local migration count therefore advanced32?33, while72tables remain. Preserve its metadata index and shared changes on rollback. Existing bank_accounts→source, SAP snapshot→JE/COA rows, approved_statement_snapshots→statement_transaction_links→bank_transactions and reconciliation_snapshots→bank_allocations reused. bankGlAnalysis is transient view data, not a signed financial snapshot or a new source of approval evidence. Amount strings remain Decimal20,4; current final allocations are explicitly not historical cutoff allocations. Source/currency/company/window errors do not fall back to a foreign statement. Pages slice the complete verified selected-statement analysis server-side; no row-level SAP calls or full sync on page open.

## Actual evidence and limits

Independent raw JE-row decryption/hash verification and canonical SQL debit/credit sums agree with the read model in actual-checks.json. Bank incomingRp727081691/outgoingRp759191076; GL incomingRp736805625/outgoingRp768915010. Both net−Rp32109385, net difference0. Closing bankRp64154337.38; historical GL and closing difference null. Bank259total/223final/36open, GL285total/223final/62open. Remaining bank inRp8782852/outRp300528493; GL inRp18506786/outRp310252427. No confirmed same-JE zero-offset group; system does not invent a reversal explanation for the bruto difference. Authenticated current matching explains36open bank rows:28MULTIPLE_EXACT_CANDIDATES and8HARD_CONSTRAINT_REVIEW. Among the latter top-ranked candidates,7fail exact residual amount and1fails verified document relationship; these are advisory reasons from authenticated candidate membership, not authority to ignore gates. Older snapshot/cutoff/source/reference-policy results are labeled stale, not reused as current conclusions. Hold/returned/rejected human decisions remain protected. Source evidence still needs historic opening/ledger and unresolved matching cases; no assertion of full reconciliation or whole-company ledger completeness.

Browser first attempts encountered confirmed actor-FK/audit-stream deadlocks during concurrent authorized Matching work. Independently owned BANK_MATCHING_LATENCY_PLAN_20261122.md already applied the FK-before-stream audit correction and read-helper changes while this task ran; the attempted audit patch here changed nothing. Preserve those external changes and record their hashes/provenance separately. BankReconciliationController and bank-summary.blade.php are shared files: this task owns only the Bank-to-GL branch, compact/view-audit integration and net/closing labels; retain the concurrent Matching async branch/endpoint mounts. Source-after package captures final integrated shared files for review, not authority to revert unrelated changes. Do not restore them from this task preimages. Following that correction, source selection and real Bank-to-GL pages succeeded. Initial failed screens/logs retained; only verified final checks count as PASS.

Final latest per-case results:25unique cases/253assertions PASS (16analysis/Bank HTTP cases139latest assertions, with only2corrected cases rerun15assertions;9Dashboard/Working Capital/audit dependencies114assertions). No assertion accumulation across overlapping runs. Independent Matching latency task reports its own64case/376assertion run separately; those are not counted here.7owned actual-browser checks/3viewport captures PASS, including automatic October statement under November cutoff, gross/net/closing semantics, native20-row pagination and statement form, missing bank statement, unsupported period and detached-DOM Matching/Dashboard reads. Desktop and mobile screenshots inspected; no page overflow. Latest current read-model check2.473s warm, independent raw JE arithmetic agrees; cold earlier check21.233s retained and not misrepresented as warm/P95. Own isolated browsers logged out/closed. Actual finance/security preserved (5cases/5snapshots/223allocations,9AR/3APruns, all claims/settlements/tasks/plans0); original5Bank/3AP histories and fresh AR/AP authenticate. Baseline already had1authorized Matching job before own browser; it completed to0jobs without financial-history changes. Full audit, protected/external hashes and reviewable source/preimages/patch package recorded under docs/evidence/bank-gl/2026-11-22/. Initial10case run9PASS/onefixture error: attempted canonical-row corruption was already rejected by existing SQL immutability trigger before the new service. Corrected test asserts trigger45000 and unchanged analyzed value; no trigger bypass. Two larger attempts were intentionally interrupted when independently running mutating fixture suites on the same Testing DB were discovered; no PASS claimed for either interrupted attempt. Final completed16-case run had14PASS and two fixture errors: a shared fake statement disk no longer matched during approval, and a gate-reason assertion used a snapshot too narrow for the mandatory seven-day search. Process-specific Laravel fake-storage token isolates only the synthetic disk; database guard/production storage/financial checksum unchanged. Gate fixture now supplies complete search coverage rather than bypassing it. Only those2cases were rerun:15assertions PASS in37.986s, with original failures retained. Final dependency results and exact latest per-case total are recorded below.

Manual: [Bank-to-GL analysis](../guides/bank-gl-analysis.md). Rollback only owned controller/view/read-model/test/docs deltas after comparing current hashes; retain concurrent AuditTrail/BankReference/read-helper fixes, all populated snapshots/allocations/audits and source directives. No schema rollback, global session/cache purge, worker kill or finance reversal. No repeated approval gate under existing authorization.
