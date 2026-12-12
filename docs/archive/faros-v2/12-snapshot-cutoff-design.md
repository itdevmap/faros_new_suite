> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Integrity seluruh snapshot/cutoff tetap diverifikasi, monitoring cache bukan finance authority. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 12 — Snapshot and cut-off design

Reuse existing immutable families: `sap_snapshots`/rows, `approved_statement_snapshots`, `reconciliation_snapshots`/`bank_allocations`, AR/AP settlements, cash snapshots/reports and management reports. They have different meanings and must not be flattened into one editable snapshot table. Existing schema/FKs: [metadata](../../faros-v2/evidence/database-local.json), [relationship diagram](03-multi-company-bank-architecture.md).

## Evidence identity

A matching result references exact source company/id/environment/CompanyDB/version, SAP completed snapshot/hash/object coverage, bank account/currency, import/checksum/parse run/source row/approved statement snapshot, requested period and cut-off, matching policy version/hash, allocation legs/economic identities and provisional/final workflow evidence. Date search tolerance ±7 days cannot admit documents or application dates after cutoff.

Current Bank raw row is immutable and derives source through account; V2 sidecar may pin source/version but must compare to that parent and original approval evidence. Existing final Bank snapshot contains account/economic evidence in its signed payload/case relationships; do not assume every desired dimension is already a direct SQL column.

## Publish and revision

At finalization reuse current atomic approval: lock actors/roles/company/source/accounts/case/resources; revalidate source/statement/hash/cutoff/allocation residual/policy; verify review/audit; publish snapshot and allocations; sign audit; convert/release reservations. No approved snapshot mutation or historical allocation deletion. Repeated identical approved request returns original result only under the existing idempotency contract; stale version/different payload refuses.

Provisional matching results/run snapshots are search evidence, not final financial snapshots. A source resync/new policy/result replaces only the mutable current pointer under version checks; previous result remains. Revision of an approved period requires a reviewed new case/version and supersession/correction contract that preserves consumed allocation history. Current engine has no general economic unallocate/reopen workflow; this design does not authorize subtracting approved allocations by deleting them. A safe correction model is a separate gated design item before any such action is exposed.

Existing approve-and-publish is atomic. A durable APPROVED state preceding a separate FINALIZED action would change the state machine and downstream readers; not silently included as a UI status rename. For the first slices, distinguish approval evidence and committed finalization facts while retaining atomic publication.

## Historical coverage and unknown balances

Bank movement matching within a verified period differs from historical GL closing balance. Current comparison requires earliest-JE coverage for full closing; a recent snapshot cannot prove an opening baseline from2020. AR/AP open amount/aging similarly needs source applications/cancellation/as-of evidence. Missing balance is null/MISSING, never numeric zero or VERIFIED after user approval alone.

No arbitrary concatenation of June–August and September–November snapshots. A future composite manifest must authenticate each component, namespace/version/period/object coverage, boundary balances, overlapping economic keys and source-time consistency; preserve original raw evidence. Manual period sync must remain explicit. Existing historical readers may reject stale source versions; immutable history is not the same thing as current-source eligibility. Do not bypass that check to make old reports appear current.

## Negative acceptance

Tampered unused raw field, missing/extra source row, altered coverage, newer covering snapshot, pending source sync, source version changed, wrong account/currency/CompanyDB, cutoff outside captured window, allocation dated after cutoff, stale reviewer/role, duplicate/economic alias and immutable update/delete all refuse. Approval without complete source proof never upgrades evidence. Privileged trigger verification remains separately outstanding; metadata0-visible trigger count is not interpreted as absence.
