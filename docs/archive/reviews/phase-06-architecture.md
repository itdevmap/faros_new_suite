> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase06 implemented relationship/data contract

Four new tables (000008), nullable coverage JSON on SAP snapshots, eight triggers. Previous migrations retained; testing empty down/up executed twice as transfer table was added before local deployment. Populated approved statement/audit retained. Runtime CRUD only; dedicated phase migrator allowlist. Exact source diff/archive in evidence/phase-06/2026-11-17.

```mermaid
erDiagram
 sap_data_sources ||--o{ sap_snapshots : namespaces
 sap_snapshots ||--o{ reconciliation_cases : evidence
 bank_accounts ||--o{ reconciliation_cases : selects
 reconciliation_cases ||--o| reconciliation_snapshots : approves
 reconciliation_snapshots ||--o{ bank_allocations : claims
 bank_transactions ||--o{ bank_allocations : partial_group
 reconciliation_snapshots ||--o{ bank_transfer_legs : links
 bank_transactions ||--o| bank_transfer_legs : unique_transfer
```

`reconciliation_cases`: UUID PK, module(bank only), company/source FKs, environment/companyDB, SAP snapshot restrictiveFK, nullable bankaccountFK, cutoff/currency, status/version, encrypted payload/hash, actor+module+request hash unique, maker/reviewer/approver restrictive userFKs, timestamps. Payload includes signed namespace, normalized allocations/evidence/remaining/result/request hash. Raw draft payload+hash/metadata/version/status mutation cannot reproduce signed latest event; approval freezes row.

`reconciliation_snapshots`: UUID PK, unique case restrictiveFK, module/source namespace/snapshot/cutoff/currency, request/current versions, encrypted payload/hash, three actors, approved time. Immutable UPDATE/DELETE. `bank_allocations`: UUID, snapshot/transaction restrictiveFKs, SAP sourceFK, journal source key+lineID, currency/DEC20,4 amount; unique snapshot-bank-JEline and indexed source/JEline+bank. Only approved snapshots consume capacity; each claim must equal a signed snapshot payload entry, blocking forged INSERT rows. Global economic JE identity survives resync, not snapshot-rowID. Bank canonical fields must match original approved parse/correction replay and link fingerprint.

`bank_transfer_legs`: banktransaction PK/restrictiveFK, immutable recon snapshotFK, exact amount/currency. One transfer relationship per bank leg; both independently fully allocated and opposite/equal/samecurrency. Transfer snapshot publishes no new bank allocation. All companies require fresh create/submit/review/approval rights. Missing side/FX evidence blocked, no actual transfer. Completed cases/snapshots/allocations/legs retained by SQL triggers.

SourceEvidence checks immutable SAP row hashes + completed run/window/source version/namespace/object coverage + signed completion checksum, pending/newer sync. Signed monotonic audit sequence handles same-second legacy captures; new snapshot model serializes microseconds. `sync.coverage` signs independently fetched earliest-JE GET evidence. Full-history closing only when snapshot begins at/before earliest JE; contradictory first-date/window reads fail. COA current balance is never an as-of baseline. Explicit account currency required, all-currencies/unknown blocked. Missing historical baseline null; movement comparison remains independent.

All bank financial operations lock actor/roles/company then source/accounts and case; company/source capacity serialization and retry3 ensure competing approvals cannot exceed bank or GL. Recompute payload/evidence/availability every stage; pending drafts don't reserve. Three actors and reviewer fresh scope, latest version, signed review, full audit chain before approval. Snapshot, allocation publication, case state and audit atomic. Approval is FAROS-only, no AR/AP state mutation. Immutable approvals require separately authorized forward correction; no destructive reopen endpoint.

Routes POST bank/cases, bank/cases/{UUID}/submit|review|return|approve; existing operational workspace GET with server filters/paging. Auth/active/CSRF, scoped source/account/case existence, transfer secondary company service policies. Pages don't load preview fixture. Local default preview stays accepted. Form pending, disabled/single-flight, success/validation/source error; candidate-use helper copies exact strings only. Partial navigation existing framework. Operational bank and statement nav retains mode; preview navigation unchanged.

Audit bank.workspace_viewed/bank.operation_rejected, recon.created/submitted/reviewed/returned/approved/snapshot_completed/action_denied and sync.coverage: IDs/checksums/version/status/namespace/counts only. Financial payload encrypted. Known limits in manual:100 allocations/case,15 rows/page,50k JE-line extraction bound, same-currency supported, historical sync366day window may leave baseline unknown, no production/live/load certification.

Primary contracts reviewed: [SAP Service Layer API](https://help.sap.com/doc/056f69366b5345a386bb8149f1700c19/10.0/en-US/Service%20Layer%20API%20Reference.html), [JournalEntries Lines](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~JournalEntries_Lines_members.html), [Payments Invoices](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~Payments_Invoices_members.html). Exact live metadata still requires actual Testing source.

Mata uang lokal company harus dikonfirmasi saat setup SAP Testing dan dikonfigurasi server melalui FAROS_SAP_LOCAL_CURRENCIES_JSON, contoh struktur {"source_id":"ISO"}. Nilai kosong memblokir interpretasi LC. JE FCCurrency eksplisit memakai FCDebit/FCCredit, bukan Debit/Credit lokal. Tidak ada default IDR. Konfigurasi master bukan bukti live; UAT metadata tetap wajib.
