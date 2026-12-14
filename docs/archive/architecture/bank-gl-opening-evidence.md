> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- PRODUCTION_GL_SOURCE_POLICY_20261212 -->
12December2026: the historical Testing-only restriction below is superseded by the already-authorized central SapPolicy Production read-only deployment gate. Request/execution/publication all recheck bank.match.view, sap.sync.execute and enabled source environment. Default-off remains denied. BankGlOpeningEvidence uses readIntegrity: bounded full ordered source/per-row hash and namespace verification without retaining annual financial projections; original metadata-only publishedContext alone is insufficient. No financial projection limit was raised or signature check removed. Collector still compares every original-period journal hash with SAP, authenticates source archive and frozen snapshot identity. Read ../reviews/BANK_GL_PRODUCTION_20261212.md for scope/evidence/actual results.
<!-- /PRODUCTION_GL_SOURCE_POLICY_20261212 -->

# Bank GL opening evidence — 22 November 2026

No migration or financial table change. An encrypted private sidecar, authenticated by existing audit_events, supplies bank-COA opening balances for an existing immutable SAP snapshot. Original snapshot, coverage, content hash and AR/AP coverage stay unchanged. Request, execution and publication require bank.match.view + sap.sync.execute and company grants. Display requires bank.match.view and fresh authenticated snapshot context. Production blocked.

```mermaid
flowchart LR
 S[Authenticated snapshot and actual activity window] --> Q[Unique SAP queue job]
 A[Registered bank COA and confirmed local currency] --> Q
 Q --> N[Targeted GET COA local Balance before and after]
 N --> T[Monthly journals through latest posting including future dates]
 T --> B[Opening = native Balance minus all later GL movements]
 Q --> H[Fallback: first journal through cutoff]
 H --> B
 T --> V[Original period journal hashes must match]
 B --> P[Encrypted proof and original archive; signed completion]
 V --> P
 P --> R[Closing = opening plus authenticated period movements]
 R --> U[Bank-to-GL comparison and account overview]
```

Native fast path only when all mapped accounts use the confirmed local currency and their COA currency is local or all currencies. Targeted ChartOfAccounts GET selects Code,AcctCurrency,Balance, with escaped exact Code and exact decimal validation. Native Balance is never displayed directly as historical closing. Every later journal is subtracted, including future posting dates. Native balances and maximum posting date are reread unchanged. Changed source/period/namespace/permission fails closed. Foreign currencies or unavailable native Balance use original historical rows. Unknown local currency is never guessed. IP/OP/invoices are not added as extra cash.

Primary SAP references: [Balance is read-only local-currency CurrTotal](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~ChartOfAccounts~Balance.html), [Service Layer ChartOfAccounts GET/select/filter](https://help.sap.com/doc/056f69366b5345a386bb8149f1700c19/10.0/en-US/Service%20Layer%20API%20Reference.html), [query options](https://help.sap.com/docs/SAP_BUSINESS_ONE/f110a154dd0f4c20bf7f3ebca9eeb794/3e5b7d980d99493f9271847450a927ef.html). Only GET business reads and existing Login/Logout session exception.

## Sidecar dictionary and retention

Private root: storage/app/private/sap-bank-gl/{runtime+database+snapshot hash}/{run UUID}/. Never public storage. proof.enc is encrypted JSON. Original journal rows are gzip-compressed then individually encrypted JSON lines in anchor-journals.enc or journals.enc. Signed bank.gl_opening_completed binds completed ciphertext checksum, snapshot, run, source/company and counts. Proof authenticates its archive SHA256 on read. Back up database/audit keys, APP_KEY and private files together. UI progress cannot replace missing evidence.

| Proof field | Meaning |
|---|---|
| schema | version 1 |
| snapshot_id / snapshot_hash | Exact immutable publication |
| company_id / source_id / source_version / environment / company_db | Exact SAP identity |
| activity_start / cutoff / snapshot_cutoff | Activity start / exact proven-through date / original immutable snapshot end; not dependency bound 1900 |
| local_currency | Confirmed arithmetic basis, rechecked on read |
| balances[currency + COA] | COA/currency and signed opening before activity_start; unique COA |
| basis / native_anchor / latest_posting_date | Native reverse calculation or first-journal fallback; original anchor retained encrypted |
| chunks / records / period_verified | Complete windows and unchanged original period evidence |
| archive / archive_sha256 / archive_format | Private original evidence, encrypted-gzip-jsonl |

Encrypted signed monthly checkpoints bind the same namespace/snapshot/mapping/currency, dates and native anchor. Archive prefix bytes/hash are checked before resume. Partial checkpoints never certify a closing balance. Existing limits remain: 10000 records/window, 500 pages/window; aggregate guard 200000 records/256MiB encrypted archive. Default 90-second slices release/resume the same queue job, max 100 attempts, timeout 580 seconds < retry_after 900. Per-record budget 540 seconds, owned lease 850 seconds. Normal sync remains at most 366 days.

Stopped-worker telemetry preserves the original queue identity; a re-reserved running job can resume after its lease expires. Failure releases only its captured lease owner. Audit actions: bank.gl_opening_queued/checkpoint/completed/failed/deferred. Status GET is authorized/scoped/no-store and strips lease-owner internals. Progress cache alone is never financial evidence.

Partial overview difference includes only nonshared account rows with both same-date bank/GL balances. Whole-company difference remains null until complete; the partial card labels its coverage. Bank account2 missing evidence is never compared with account1 or replaced by zero. No matching, approval, AR/AP or Working Capital completion is implied.


### Explicit historical comparison bound (12 December2026)

An opening proof may be requested for an explicit comparison date within the authenticated snapshot activity window. Default remains the entire snapshot end. Request state `verified_through` and signed queued audit label bind that date; execution rejects a widened/tampered date. Collector retains every later journal needed for the native reverse calculation, but compares the exact original/source journal set only through the requested target. `period_verified_through` and `verified_journal_count` are additive signed encrypted proof fields, not schema changes. Legacy proofs without this field use original cutoff. `opening(..., through)` and `closing` reject dates later than the proof bound; overview passes its balanceDate. A completed progress cache alone still provides no evidence.

Actual SMA snapshot ends12December, but customer compares10December. All21228original journals are unchanged;4additional SAP journals are dated12December. Strict full-period preparation remains blocked for12December until source refresh includes those rows. A signed proof explicitly through10December is valid, because its historical prefix is unchanged and native reverse balance includes later postings. No old snapshot is rewritten, no future journal is silently dropped from native balances, and no12December closing is certified. A signed checkpoint can be resumed only under the same original snapshot/source/native anchor/mappings; requested prefix hashes are recomputed from the authenticated encrypted archive, not trusted from an old checkpoint's hash map.


### Historical proof rollback safety

Final historical proof `cutoff` equals the proven comparison date (10 December in this case); `snapshot_cutoff` separately binds original immutable publication end (12 December). `period_verified_through` agrees with cutoff. New readers validate both identities and reject later requested dates. Pre-fix readers require cutoff=snapshot end and therefore reject these partial proofs safely. Legacy full proofs without snapshot_cutoff retain original full-end behavior. Request uniqueness includes signed run UUID, while active request and execution locks remain snapshot-scoped; an obsolete queued job cannot suppress retry or overwrite newest state.
