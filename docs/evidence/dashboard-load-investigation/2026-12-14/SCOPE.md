# Dashboard load repair and diagnosis - 14 December 2026

User authorization: repair Dashboard 1 load; analyze why Dashboard 2 has no amounts. Existing maintenance scope, no new business phase.

Ownership: DashboardDisplayVersion and, only if required, DashboardDisplayProjection; focused new/extended dashboard tests; owned diagnostics, guide/review/evidence. Shared phase/decision/handover documentation append only. Preserve concurrent statement parsing, bank worker controls and all existing dirty files.

Impact: Dashboard 1 financial display, its native AR/AP components and directly shared display-version readers. Dashboard 2 diagnosis and regression if shared version logic changes. No unrelated sweep.

Acceptance: materially reduce measured Dashboard 1 request cost against same-source before samples; cached display does not re-read large encrypted payloads unnecessarily; all fields/identities/mutations remain bound, source/cutoff/rights/audit/file evidence fail closed. No SAP request/write or financial approval. Dashboard 2 explanation supported by real scoped worker/cache/publication and approved-statement evidence. Unknown amounts remain unavailable, not zero. Original publication verifiers remain authoritative.

Rollback: restore only owned runtime hunks from preimages, retain all audit/financial/source/job history. No cache-wide flush, worker stop or grant/source changes. No schema change planned; if warranted, document before migration. Tests use isolated Testing fixtures, not production mutation. Provide focused evidence, guide, audit, handover and screenshots of affected flows; no fabricated business UAT.

Implementation decision: reuse existing append-only evidence_read_generations for SAP row changes only while exact installed SQL immutability/generation trigger contracts are present. Otherwise fall back to complete row fingerprint. Complete mutable-row bytes remain hashed; completed AR/AP run payloads and audit payloads can use immutable identity/hash only with exact active SQL guards. Full worker verification and file checks remain. No trigger/schema edits. Both Dashboard 1 paths are measured; shared Dashboard 2 receives only equivalent display-key efficiency, no balance-rule repair.

Contract clarification: runtime CRUD credentials cannot see information_schema.TRIGGERS. Do not grant DDL privileges. Follow the existing DocumentWorkspaceDisplay contract: gate optimized reads on installed migrations, validate actual immutable/generation behavior in focused integration tests, and retain complete-digest fallback for older schemas. This trusts installed SQL contracts just as the original verifier/readers do; deployment administrators must retain those guards. No claim of runtime trigger enumeration.
