# Direct completion of bank matching allocations

User instruction supersedes the former Matching approval handoff: remove Batch Approval, review/approval cards, links and pending-review messages from Matching; saving a valid full manual allocation completes matching immediately.

Scope: the Matching HTTP save path records an explicit terminal `matched` case and `ALLOCATED` matching workflow state, with signed allocation evidence and capacity reservations, no approval-policy binding, batch submission or fabricated reviewer/approver. This completes matching only; it must not manufacture an approved financial snapshot. Existing financial publication/reversal, AR/AP and bank-document approvals retain their separate provenance and permissions.

Keep source/company/environment/currency/cutoff validation, exact decimal calculations, row capacities, idempotency, hold/access checks and audit authentication. Nonzero remainder/difference stays visible. Existing operational history is retained; no bulk conversion, operational rematch or financial mutation will be executed by this implementation.

Acceptance: a creator can save a full manual/group allocation without submit/review/approve rights or policy configuration; response returns to Matching without case-review anchor; status is Matched, allocation destinations remain visible and protected across reloads/rematch attempts. No Matching markup exposes batch/review/history panels even via old case links. Terminal recorded cases cannot transition into approval, and repeated requests cannot duplicate allocations. Scope/overcapacity/hold/permission failures remain rejected.

Validation: isolated QA for end-to-end HTTP save, idempotency, immutable audit proof, capacity ownership, UI absence of approval controls, Bank-to-GL pairing and negative guards. Browser uses synthetic data only. No schema/environment migration. Roll back only owned direct-completion branches and UI changes; keep all existing records and unrelated work.
