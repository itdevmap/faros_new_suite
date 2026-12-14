# Bank snapshot capacity and allocation timeout — 13 December 2026

## Scope before coding

User requests immediate repair of “snapshot terlalu besar” and “waktu pemuatan habis” in Bank Matching detail and Multiple Allocation. Impact: Matching candidate preparation, authenticated bank snapshot projection, allocation catalog/search and directly related manual draft/approval capacity guards; shared AR/AP reader must retain its contracts. Existing phase maintenance, no new phase or deployment.

Ownership planned: narrowly scoped SnapshotEvidence and new bank-specific retained projection if diagnosis warrants it; BankWorkspaceProjection/catalog preparation only where required; Multiple Allocation bounded polling and focused tests/helpers/docs. Preserve concurrent Dashboard performance, Maybank parsing, managed-worker and all other dirty changes. Record task-start preimages before each runtime edit. No schema change expected.

Acceptance: reproduce exact affected PMI account/snapshot read with aggregate-only diagnostics; retain full ordered raw source/row/namespace/signature verification and complete bank journals, all cash/payment links, partner conflicts and document capacity; no global memory-limit increase or truncated success. Large non-bank financial detail must not consume bank-only retained memory. Catalog becomes available through existing worker without a 60second overall polling timeout during healthy preparation. Enforce source revision, permissions, cutoff, cancellation, double-count/partial and approval negatives. Actual finance history stays unchanged by diagnostics/display preparation.

Rollback: merge only owned contextual hunks/new files after latest hash review. Preserve other agents' edits, immutable source/audit/finance and queue history; no database/queue reset, deleting reservations or killing active workers. If a reload is necessary, request cooperative stop only after checking exact process/queue ownership and wait both locks. Keep old failure history. No SAP business write.

## Evidence

Completed verification is recorded below. Evidence root docs/evidence/bank-snapshot-capacity/2026-12-13/.


Measured PMI2026 source71908a44 has55,549raw rows including5,515invoices/741MBencrypted,39,194journals/361MB and a3,063,380byte largest invoice. At CLI128MiB, per-row decoder headroom correctly refuses before full scan (38.142s/24MiBpeak); web cold reads must remain deferred. Managed512MiB workers separately failed retained16MiB budget. Chosen change: bank-only projection omits invoice item/installment/downpayment settlement collections unused by Bank, while retaining every header, every payment allocation, all partner evidence and complete related journals. AR/AP FinancialEvidenceProjection remains unchanged; full raw canonical validation remains. Include new projection class in cache code identity. Polling will give healthy preparation a bounded10minute window with per-request timeout, revision/navigation cancellation and hidden-tab pause, preserving selected allocations.

User explicitly confirmed PMI local currency IDR via async reply13December2026. Scope extension before configuration change: only source3 entry in ignored local .env FAROS_SAP_LOCAL_CURRENCIES_JSON; preserve all other source mappings/credentials, record sanitized signed source.local_currency_configured audit. No bank-master or SAP change. Existing workers require cooperative reload to read this confirmed setting.


Actual post-fix preparation account7 completed3,767GL lines and15,941catalog documents,8,646,365uncompressed JSON bytes (174.968s/176MiBpeak). This exceeds the existing8MiB cache entry cap by257,757bytes: old code returned a synchronous result but never cached the document sibling, so async requests remained pending. Scope before codec change: losslessly encode repeated catalog keys once as shared columns, retain every value/order/null, restore normal row arrays on read, enforce8MiB per-entry and reject malformed shape. No catalog truncation or raised cache limit. Test cache round-trip/parity/corruption and actual warm128MiB read.

Dependency before job edit: large full display payload is not cached under8MiB although companion projections fit. Legacy WarmBankWorkspaceProjection always asks for full, repeatedly rebuilding after successful companion preparation. Carry the requested display kind (default documents for legacy jobs) through the same unique existing job, preserving execute-time permissions and all companions built on a cold scan. Add focused dispatch/target tests; no new queue or job replay/reset.


## Final implementation and actual recovery

Five runtime paths: SnapshotEvidence selector; new BankFinancialProjection; BankWorkspaceProjection cache code binding/lossless shared-column encoding/shape checks; existing WarmBankWorkspaceProjection requested-kind payload; bank-multiple-allocation.js bounded visible polling. Ten runtime/test/helper paths in manifest.json; four task-start preimages and contextual owned.patch preserve all other dirty work. No controller, financial engine, permission rule, source registry or schema edit. Ignored local .env changed only source3 currency mapping from absent to user-confirmed IDR; mappings1/2 preserved. Configuration audit8c17ddeb-d84c-4b5e-8611-e797257f9c9d authenticates.

Every original source row/field, including omitted invoice settlement detail, is hashed and authenticated before retention. Bank keeps complete relevant journals/payment links and all bank-used document headers, including partner conflicts and unlinked documents. General/AR/AP projection stays unchanged. Decoder/retained16MiB/GL line/8MiB cache entry bounds remain. No truncated source or catalog success.

Actual PMI snapshot71908a44-119e-4ea3-8ed9-4ff841f91f8b/company3/source3/Production, cutoff10December2026: source reader passed full canonical verification; initial compact version retained15,758,845bytes with108MiBpeak (before final header-only reduction). Missing local currency then correctly held the engine until explicit user confirmation. Final preparation produced3,767GL lines and15,941catalog documents; the uncompressed document rows8,646,365bytes exceed8MiB, explaining the old never-cached async cycle. Shared-column encoding now persists the complete catalog. Last cold preparation109.315s/208MiBpeak under512MiB CLI. Final warm128MiB read0.851s/90MiBpeak; authorized controller page1HTTP200/15rows/1.622s/98MiBpeak, page1063HTTP200/11rows/1.246s. Both total15941/source revision checks agree. These are direct controller requests with the original authorized actor, not a real-user browser login or latency SLA.

Candidate-only normal refresh recovered four failed contexts (no automatic approval policy links):

| Account | Run | Completed verified results | Outcome |
|---|---|---:|---|
|7|69367d3f-0c88-484f-88e3-6b5a79e2be3d|97|83MATCHED,5AMBIGUOUS,9NEEDS_REVIEW|
|8|386ecf0f-9371-4bb5-b219-df14e5f3cc5b|51|42MATCHED,6AMBIGUOUS,3NEEDS_REVIEW|
|9|5323fd69-5469-49d7-97a3-bc1ff089d666|24|9MATCHED,9AMBIGUOUS,6NEEDS_REVIEW|
|11|40c898f6-dcb5-42d7-960e-f0bb35c8a1b8|8|4MATCHED,4AMBIGUOUS|

All180result payload signatures and run proofs verify.138MATCHED are provisional, not financial approval;24ambiguous/18review remain honest. Old failed runs retained. No case approval, final allocation, bank-master edit or SAP business request/write was performed. Currency-dependent SAP worker was reloaded only after exact idle/emptySAPqueue checks; reconciliation stop requests let active jobs finish and both locks release. Latest SAP/reconciliation supervised workers active, intake/web preserved. Existing display backlog continues normally; no queue deletion/retry-all or empty-global-queue claim.

## Verification and preservation

Latest-per-case39tests/213assertions PASS,0skip/0fail; final-focused38/205 plus final-source-job-verified8/42 overlap7. Tests cover large source/header/candidate/catalog exact parity; unchanged AR/AP settlement collections; omitted-field tamper/extra canonical row; finite budgets; cutoff/source/currency; codec complete15941row round-trip, heterogeneous/empty catalogs, malformed columns/expiry/scope; job requested/legacy target; allocation parent-child double count, overcapacity/unknown/duplicate, partial reuse after approval, source permissions, Production candidate reads, current display transactions. Test-verification.json records provenance; no unrelated full sweep or canonical UAT update.

Twelve Chrome checks PASS with canonical Blade partial/actual module, synthetic transport and accelerated clock: preparation beyond60simulatedseconds, loaded selection, request timeout retaining choices, hidden pause/visible resume, finite overall deadline, source revision rejection, private search body, desktop1672/mobile390 no overflow, no finance submission/JS exception. Screenshots visually inspected in browser/desktop.png and mobile.png; own browser/server stopped. This technical transport fixture is not a full authenticated Production-browser/business UAT claim.

Ten scoped static/runtime checks pass:7PHP lints,2Python ASTs and actual Chrome ESM execution (Node unavailable). No owned Blade change; canonical partial rendered for browser verification.35existing migrations Ran; no new migration/table/FK or ERD/data dictionary change. Relationship diagram in architecture/BANK_SNAPSHOT_CAPACITY.md.

Earlier broad test attempts interrupted on shared Testing activity; final complete runs supersede them. New source tests now construct a signed SAP source without an unrelated bank-statement approval lifecycle. Initial synthetic account with underscore failed existing format validation; corrected fixture. Supplemental job mock omitted snapshot.sap_data_source_id and initially failed with sanitized preparation error; corrected mock metadata and latest8/42PASS. Failed logs, interruption notes and reruns retained; no negative test bypass or fabricated pass.

Before/after full-row fingerprints identical for all10tracked source/finance/security tables:4sources/12snapshots/15accounts/615canonicalbankrows/313finalallocations/7cases/7finalsnapshots, plus user_roles/user_company_access/role_permissions. Ordinary analysis results/reservations, view/config/delivery audits and private caches are expected changes. No synthetic Production records.

## User guide, audit and rollback

User Ctrl+F5, PMIProduction, Bank/Matching same account/cutoff, then +TambahAlokasi. No new upload/sync is required for these retained documents. Read guides/BANK_SNAPSHOT_AND_CATALOG_RECOVERY.md. Engineering audit recorded separately in record.json binds manifest checksum, not financial approval. Evidence: prepare-7/warm-7/catalog-1/catalog-1063/results/configure-currency/before/after JSON; test-verification/static-checks/manifest/owned.patch, runtime before/after, migrations and browser artifacts.

Cold full authentication remains about90-186seconds locally and can be affected by queue/I/O contention. Web uses prepared evidence, not unbounded raw reads.20second individual requests,240pending responses/10minute visible preparation bound and explicit retry preserve unsaved amounts. Cache remains900seconds and8MiB JSON per entry; a genuinely larger retained/catalog projection fails closed rather than truncating. No Windows hard-timeout/reboot/service/Production deployment certification. Technical completion does not open a new phase.

Rollback only owned hunks/new files after latest hash review; cooperative reload after current jobs and both locks free. Revert only source3 currency key if rollback requires it, preserving all other mappings and credentials. Keep all originals/signed snapshots/audits/failed and recovered analyses/reservations/finance and queue history. Do not restore entire dirty files, reset DB/cache/queues, disable guards or kill active jobs.

Final runtime observation: an additional cooperative stop sentinel appeared after the earlier restart (failures0, bothlocksfree); exact origin not established. Authorized ensure restarted reconciliation supervisor8760/worker8132; finalcompletion checks allPASS. No activejobkill or attribution to crash/OOM. Existing backlog preserved. See completion.json/runtime_note.
