> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Temporary global reference exception

User-authorized19November2026; local/Testing runtime with original per-company finance authority. No schema/migration change. Append-only signed global policy, never modify source references or immutable historical results. Default is strict when no exception exists or the signed revision is disabled. No inferred expiration: active until explicitly disabled.

```mermaid
flowchart LR
    U[Authorized configuration actor] --> A[Signed exception revision in audit_events]
    A --> R[Matching run pins revision and weights]
    R --> C[Candidate records actual reference match and effective exception]
    C --> G{All other gates and unique available pair}
    G --> W[Original FAROS financial workflow]
    A --> F[Fresh revision guard at every linked-case stage]
    F --> W
    W --> S[Approved snapshot and final bank allocation]
    A --> X[New strict revision on disable]
```

| Existing storage / added metadata | Meaning |
|---|---|
| audit_events: matching.reference_exception_configured | entity_type=bank_reference_exception, entity_id=all_sources; signed description JSON and checksum, actor, enabled/version/reason metadata. |
| Definition | schema=bank-reference-exception-v1; scope=all_companies_and_sources; enabled; configured_by; version; reason=TEMPORARY_REFERENCE_SOCIALIZATION; expires_at=null. |
| bank_matching_runs.policy.reference_exception | Bound event_id and exact definition, covered by existing run content hash and matching.queued signature. Engine bank-v2.4. Canonical hash comparison handles MySQL JSON key ordering. |
| candidate payload.reference_verification | matched records real reference comparison; waived records whether exception supplied missing points/gate; exception_event_id identifies authority when used. Original bank reference remains unchanged. |
| candidate confidence.components.reference | Full pinned reference weight when actual match or authorized exception applies. |
| candidate hard_constraints.strong_reference | Effective gate. UI explicitly labels a waived gate and does not present it as proven external evidence. |
| matching.reference_exception_case | Case checksum, run and exception event IDs; immutable provenance for original workflow stage checks. |
| Original snapshots/allocations/reservations | Unchanged publisher and financial arithmetic; signed release only for unclaimed stale-policy result reservations. Approved history retained after policy disable. |

Configuration requires admin.roles and original mutation locks. Every run verifies historical bound policy integrity; every matching/acceptance and linked case submit/review/approve checks the current revision under existing source/account/authority locks plus audit-stream serialization. Current reads and raw event HMAC verification avoid trusting an older outer MVCC read view. Return/reject remain possible so revocation does not trap a case from authorized review.

Without a strong-reference gate, original-amount indexing alone cannot establish uniqueness: another GL row can have a different original nominal but the same residual after an approved partial allocation. Exception-enabled runs enumerate the full same-direction7day window, retain the existing200-candidate completeness limit and make truncated searches review-only. All other gates remain unchanged.

Matching cannot replace current results while automatic approval is still completing on the same account/current policy. The workbench waits for both matching and approval. Publication retries occur after final approval only if a genuinely newer signed snapshot/approved-statement publication exists after run queueing, avoiding an older pre-existing context overwriting active proposals. Original source namespace, capacity, holds, human rejection, permissions and workflow remain authoritative.

Rollback: signed disabled revision; old evidence remains immutable, pending exception-linked stages stop, new runs restore strict references. Do not silently reverse already-approved snapshots or release claimed case capacity. Preserve original source/audit/UAT evidence and compare hashes before restoring owned source deltas.
