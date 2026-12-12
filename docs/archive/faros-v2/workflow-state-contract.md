> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Workflow and capacity contract — implemented

Authority: user preapproved all B1–B8 scopes and delegated routine decisions. This document supplies the explicit state-machine contract required by scope16 before adding terminal rejection. No SAP posting or reversal is introduced.

| Action | Required current case | Actor / policy | Result |
|---|---|---|---|
|Create|New request key; verified source/namespace/cutoff/capacity|Existing create/reconcile permission; policy binding|Immutable draft payload; bank capacity reserved when V2 protection applies|
|Submit|draft / changes_requested; expected version|Original maker; submit permission and preparer policy|submitted / Current IN_REVIEW|
|Review|submitted; expected version|Independent reviewer, current permission and reviewer policy|reviewed / Current PENDING_APPROVAL|
|Return|submitted / reviewed; expected version|Independent review permission|changes_requested / Current RETURNED; release only that bank case's reservations|
|Reject|submitted / reviewed; expected version|Independent reviewer and reviewer policy|Terminal rejected / Current REJECTED; release only that bank case's reservations; retain payload and signed history|
|Approve|reviewed; expected version|Independent approver, fresh reviewer grants, policy and financial evidence|Atomic immutable approved snapshot + final allocations; converted reservations; Current FINALIZED only as defined by full bank allocation|

Testing's existing explicit single-actor opt-in remains available where already authorized; Production independence is retained. A rejected case cannot be submitted, reviewed or approved again. Create a new manual proposal after review. Repeating a matching run preserves unresolved human rejection and never silently restores automatic matching. Return allows correction through a new immutable proposal or revalidation of the existing unchanged payload. A new unclaimed result clears a returned/previous case pointer so the old owner cannot contaminate the next proposal. Final approved cases cannot be returned or rejected; these actions never undo financial snapshots.

Matching state is independent: MATCHED, PARTIAL_MATCH, UNMATCHED, DISCREPANCY, AMBIGUOUS, NEEDS_REVIEW. Workflow state records DRAFT, READY_FOR_REVIEW, IN_REVIEW, PENDING_APPROVAL, RETURNED, REJECTED, ON_HOLD or FINALIZED. Case `approved` and completed snapshot publication happen in one transaction; no artificial intermediate progress is displayed. Partial final allocations remain partial and keep unresolved work visible.

Task claim/assignment never grants financial authority. Eligible assignees require view plus create, review or approve permission for that company. Claiming or assigning a held task preserves ON_HOLD. Escalation while held only raises priority. Explicit reviewer reopen is required to resume. Hold blocks new proposals, acceptance and case continuation, including transfer legs. Post-final investigations do not rewrite the finalized financial state.

Return/reject may release a case's capacity but preserve a signed ON_HOLD current state until explicit task reopen. Rerunning matching cannot clear it or replace its task. Proposal dismissal authenticates the original run, current state and reservation; it is available to its creator with create permission or a company reviewer with review permission. Stale source/snapshot versions cannot be accepted, but an unclaimed proposal may be released within its unchanged active company/source/environment/CompanyDB identity. Namespace changes still refuse; no stale evidence is approved by this release.

Bank and JE capacity use one economic identity across payment display and journal lines, source/account locks, authenticated final allocations and signed pending reservations. Manual and automatic paths share these checks. Disabling UI/worker feature flags does not remove existing reservation or hold protection. Return/reject/dismiss release checked owners only. Original financial publishers remain the only writers of finalized allocations.

Pre-V2 canonical transactions without financial allocations can receive an initial signed UNMATCHED/DRAFT sidecar through the exact local/Testing CLI initializer. Actor is null with explicit technical-initialization provenance; it cannot modify an existing state or set a match/approval. SMA's 259 original rows were initialized this way. Original source files, canonical amounts, approval records and financial allocation counts are unchanged. Historical allocations require separately verified initialization rather than guessed finalized status.

Resource bounds: lookup at most 200 candidate identities; if incomplete, evaluate at most 40 nearest candidates for manual review and never auto-match. Store at most 20 recommendations per transaction, retaining evaluated/truncated metadata in the immutable result. Exact eligible candidates are prioritized independently of configurable ranking weights. Group proposals are manual and at most 10 parts. Oversized/ambiguous inputs remain explicit review/failure states, not successful complete ingestion.
