> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# Dependency and ownership matrix

Phase B implementation record - 19 November 2026.

| Existing component | Current function / dependency | Classification / implemented change | Risk and check |
|---|---|---|---|
| SnapshotEvidence, SAP Service Layer, SapRegistry | Authenticated read-only source / namespace | REUSE; no provider write changes | SAP negative tests and fresh source guards |
| FinancialEvidenceProjection | Financial payload projection | EXTEND SAFELY; display/status/reference fields and minimal payment instruments | AR/AP/source regressions; no card/check secrets projected |
| DocumentSettlement | Exact source allocation / historical balance | EXTEND SAFELY; verified native instrument totals and global payment completeness guard | AR/AP/Holding/WC regression, unknown != zero |
| ReconciliationWorkflow / ApprovalPolicy | Independent stages / immutable snapshots | EXTEND SAFELY; only ar_allocation revalidation and claim lifecycle hooks | Capacity, return/reject, audit, role and source negatives |
| WorkspaceController / DocumentReconciliationController | Existing routes / aliases | EXTEND SAFELY behind ar_workspace flag | Old AR aliases and AP route checked |
| GlobalSourceContext / source middleware | Server-enforced source isolation | EXTEND SAFELY; register new scoped models | Revision/source/permission negatives |
| Bank controller and allocation JS | Existing document picker / cash leg | EXTEND SAFELY; permission-gated AR reference link only | No allocation arithmetic/automation/reference-policy change |
| CashEvidence.invoice | Approved outstanding eligibility for plans | EXTEND SAFELY; reject forecasting funds held in active unapplied AR proposals as a second receipt | Signed claims including released history; WC regression |
| AR analysis / recommendations / proposals / exceptions | New journey/read model | ADD NEW using existing contracts | Tests and provenance in document 15 |
| Four AR sidecars / queue job / scoped views and CSS | Indexed cache, claims, tasks | ADD NEW; one additive migration | Immutable results, retained history, no reset |
| Sidebar, logo, lighthouse, skyline, fonts, notifications, global selectors | Existing premium shell | REUSE; original assets retained | Native browser screenshots at five widths |
| Bank automation and reference waiver, AP behavior, WC arithmetic, existing reports, canonical UAT | Existing finance policy and audit history | NO CHANGE except documented WC reader guard | Focused dependency scope, no full application sweep |

Exact file hashes/diffs are generated into Phase B delivery evidence. No Git executable/repository was available; no clean-working-tree or commit claim is made. Original migrations and canonical UAT are compared against the pre-change hash baseline.
