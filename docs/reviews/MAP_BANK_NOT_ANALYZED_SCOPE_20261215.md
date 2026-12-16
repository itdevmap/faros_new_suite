# MAP Bank Matching diagnosis - 15 December 2026

Request: explain why MAP bank transactions still show Belum dianalisis. Read-only investigation, not a matching retry or financial approval.

Impact scope: Bank reconciliation / Matching, approved statement publication, source-scoped SAP snapshot metadata and original reconciliation queue/runtime. Dashboard, AR/AP, source settings and business UAT are outside this request.

Ownership: this scope, scripts/map-bank-analysis-diagnose.php, docs/evidence/map-bank-not-analyzed/2026-12-15 and the corresponding diagnostic review. Preserve all existing dirty files. No application source changes or migration.

Acceptance: reconcile exact visible-label predicate to current MAP Production rows per account; compare statement approvals, matching runs/results, covered snapshots, queue delivery and worker observations; distinguish verified facts from unresolved causes. Authenticate retained current/result/run proofs with existing services. Never serialize full account numbers, transaction descriptions, raw jobs/exceptions or credentials.

Rollback: remove only these diagnostic artifacts if required. Database access is enforced read-only for the inspection, HTTP calls are prevented, and no recovery/dispatch/approval action is invoked. No database rollback or worker intervention is needed. Original relationships remain approved statement -> bank transaction -> current matching state -> immutable result -> matching run -> SAP snapshot.
