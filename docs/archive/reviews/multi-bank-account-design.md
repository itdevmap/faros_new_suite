> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multi Bank Account — proposal perbaikan minimum

17 November 2026. **PROPOSAL; belum dijalankan.** [Audit](multi-bank-account-audit.md), [scope](multi-bank-account-plan.md), [test matrix](multi-bank-account-test-matrix.md).

## A. Registrasi, master dan dropdown

Gunakan bank_accounts existing dan satu GL SAP tersendiri per rekening seperti konfirmasi pengguna. Jangan mengganti index identitas menjadi UNIQUE(company_id) atau menghapus existing identity guard. Nomor tetap string terenkripsi; leading zero dipertahankan. Normalisasi bank_code konsisten; jangan menebak negara atau menganggap nomor unik global. Dukungan lintas negara/identitas bank tambahan diperluas hanya jika data nyata membutuhkannya; jangan membuat tabel bank duplikat tanpa kebutuhan.

Administrasi → Master Rekening Bank, tab Daftar Rekening / Tambah Rekening / Mapping SAP GL / Hak Akses / Riwayat. Reuse mint theme/cards/forms existing; server-side filters company/bank/currency/status/query dan pagination. Account alias/name wajib terdefinisi untuk master baru; existing master menampilkan fallback masked yang jelas sampai admin melengkapi, tanpa membuat data fiktif. Edit versi/reason, nonaktif dengan signed audit, tanpa delete. Identitas rekening/source/currency yang mempunyai history tidak boleh ditulis ulang; koreksi harus menjaga original provenance dan versions.

Dropdown upload memakai lookup terotorisasi yang dapat dipaginasi/search server-side, tidak list `limit(100)` yang terpotong diam-diam. Label bank—alias—****last_four—currency; selalu placeholder kosong. Pilih company lalu ambil semua rekening aktif yang diizinkan account grant + upload permission. Tampilkan alasan kosong yang membedakan belum ada master, inactive, source berbeda dan belum mempunyai hak. Save gagal menampilkan safe error pada form dan mempertahankan field nonsensitif; input rekening penuh harus diisi ulang. Pengujian browser wajib mencakup save pertama → buka form lagi → save kedua dengan source context aktif, loading/retry dan tab navigation. Selesaikan penyebab register yang belum terbukti sebelum menyatakan fix.

GL dipilih dari fresh Service Layer COA melalui SapBankGl existing. Pada create/update, parent source lock yang sudah ada mengamankan pengecekan tidak ada rekening aktif lain menggunakan source+company+environment+GL sama. Tidak ada perubahan SAP. Perubahan mapping menaikkan version dan mencatat old/new aman, source/companyDB/version binding; revalidation/pending work lama harus fail closed sesuai aturan existing. Approved evidence tidak ditulis ulang.

## B. Hak akses per rekening

Tambah explicit account grant per user dengan mode selected atau all_accounts untuk company/environment yang ditentukan. Default deny; existing company grant tidak otomatis menjadi all_accounts. Semua akses tetap memerlukan permission existing dan company grant. Mode all_accounts harus explicit, ditampilkan jelas mencakup rekening baru, dan disetujui Admin yang berhak; tidak otomatis mengikuti company view. Selected mode dapat mencakup1/2/5rekening.

Recheck di route/service/query, background job, private download/preview, parsing/review/approval, both transfer legs, Working Capital/Funding, laporan capture/read/export/print. Company aggregate/capture yang scope rekeningnya tidak lengkap harus ditolak atau berlabel subset, bukan diam-diam menjadi total perusahaan. Capture lama yang tidak mempunyai daftar account ids tepercaya harus tetap memakai persyaratan konservatif full relevant account rights; jangan decrypt dengan hak dua rekening lalu membocorkan lima rekening. Revocation berlaku untuk arsip dan export yang sedang diproses. Tidak mengubah role/company/user nyata saat rollout tanpa instruksi assignment yang sah; anti-self-escalation existing tetap.

Ownership kandidat: AccessControl dan service `BankAccountAccess` kecil; security administration/controller; model; intake/Gmail/parsing/bank/WorkingCapital/report adapters. Gunakan helper tersentralisasi agar policy tidak diduplikasi pada setiap controller. Jangan menulis ulang RBAC/approval engine.

## C. Histori, email, matching, saldo

Mailbox connection existing merupakan verified configuration target, tetapi identitas attachment harus divalidasi sesudah safe scan/parsing dan sebelum pengesahan account assignment. Unknown/ambiguous/mismatch masuk manual review, bukan auto ke rekening pertama. Reuse import/quarantine/review pipeline; jika diperlukan status/assignment proposal baru, tambahkan tanpa mengubah immutable origin fields atau memindahkan approved statement. Assignment correction membuat revisi/provenance baru dan audit beralasan. Gmail tidak diberi send/modify/delete rights.

Matching mempertahankan account id dalam transactions/allocations/snapshots; semua-rekening adalah mode ringkasan eksplisit, aksi matching tetap memilih rekening dan SAP source/cutoff tertentu. Transfers memeriksa kedua rekening dan hak masing-masing, termasuk satu perusahaan. Histori inactive tetap dibaca sesuai grant; syarat aktif diterapkan pada aksi baru. Jangan menonaktifkan signed source integrity, double-allocation guards atau three-actor approval supaya arsip terlihat.

Saldo per account menampilkan company, bank, alias/masked identity, currency, cutoff, verified/provisional/missing dan available funds. Agregasi streaming/paginated mempertahankan exact decimals, complete coverage dan unknown propagation; batas kerja per batch boleh tetap ada dengan status incomplete/resume, bukan maksimum rekening master atau total parsial tanpa penjelasan. IDR/USD tidak dicampur. Reuse CashEvidence; tetap tolak GL ambigu. Existing cap100 kalkulasi/report harus ditangani untuk memenuhi requirement tanpa batas jumlah rekening.

## D. Budget perusahaan

Existing budget snapshots terikat account. Tambahkan company baseline yang eksplisit, beserta alokasi rekening opsional dan version/source references; reuse workflow/evidence/approval yang ada. Jangan membuat budget company dengan menyalin angka sama ke semua account. Baseline awal dibekukan; reforecast revision baru; account detail/actual diikat sekali dan diuji antiduplikasi. Original account snapshots/history tetap dibaca sebagai legacy account budgets dan tidak diam-diam dipromosikan menjadi company-approved budget. Company baseline baru membutuhkan independent approvals lengkap, cutoff dan full authorized account coverage. Rencana AR/AP, Forecast, Budget vs Actual dan Funding Holding tetap tab/fungsi terpisah.

Desain detail amendment budget harus diselesaikan terhadap schema/evidence existing sebelum coding bagian ini. Proposal ini tidak memberi izin melewati approval cutoff/budget. Baca WEEKLY_BUDGET_DESIGN, UI08/09 dan fixture JSON sebelum perubahan Working Capital.

## Proposal ERD / data dictionary

Relasi existing tetap:

```mermaid
erDiagram
    companies ||--o{ bank_accounts : owns
    sap_data_sources o|--o{ bank_accounts : scoped_GL_mapping
    bank_accounts ||--o{ statement_imports : receives
    bank_accounts ||--o{ bank_statements : identifies
    bank_accounts ||--o{ bank_transactions : contains
    bank_accounts ||--o| mailbox_connections : targets
    bank_accounts ||--o{ cash_workflows : legacy_account_plans
    users ||--o{ bank_account_access_scopes : authorized_scope
    companies ||--o{ bank_account_access_scopes : bounds
    bank_account_access_scopes ||--o{ user_bank_account_access : selected_accounts
    bank_accounts ||--o{ user_bank_account_access : permits
```

Tidak ada tabel banks existing; bank_code adalah identitas bank yang dipakai aplikasi. Satu bank_code dapat mempunyai banyak bank_accounts. Source mapping tetap nullable FK di bank_accounts karena satu GL per rekening per namespace sudah memadai untuk kebutuhan yang dikonfirmasi. CompanyDB berasal dari validated source; salin ke evidence/version binding, bukan invent master CompanyDB kedua.

| Proposal perubahan | Kolom / key | Aturan |
|---|---|---|
| bank_accounts additive | nullable account_alias varchar120, nullable account_name varchar160; existing version dipakai | Legacy null aman; name ditampilkan/mask sesuai kebijakan, bukan disalin ke audit mentah. Identity/source/currency existing dipertahankan. |
| bank_account_access_scopes baru | id PK; user_id/company_id FK RESTRICT; environment; mode selected/all_accounts; revision; timestamps; UNIQUE(user_id,company_id,environment) | Tidak ada row = tidak ada grant. Parent scope tetap memerlukan company permission. |
| user_bank_account_access baru | scope_id/bank_account_id FK RESTRICT, composite PK; timestamps | Service memvalidasi account.company/env sesuai parent di transaksi; mode selected memerlukan row eksplisit. Revoke/changed audit memakai IDs/revision. |
| Company budget amendment | proposal company baseline/version + optional account allocations; exact fields sesudah detail schema reuse diselesaikan | Tidak menghapus/memutasi cash_workflows/cash_snapshots lama. Approval baru terpisah. Belum berupa migration siap apply. |

Rancangan migration aman untuk master/access:

1. Preflight17migration/hash, schema, full audit, row counts dan duplicate/invalid namespace metadata; backup terproteksi sebelum DDL. Periksa lagi migration nomor terbaru sebelum memberi filename.
2. Add nullable alias/name saja pada bank_accounts; create dua tabel grant dengan restrictive FKs dan indexes di atas. Tidak mengubah existing index/account_hash/encryption keys/source/version, tidak insert fixture, tidak backfill all_accounts atau role grants.
3. Jalankan migrasi additive di exact Testing schema menggunakan migrator existing. Runtime CRUD tidak diberi DDL. Test duplicate denial, namespace/revocation/concurrency, data preservation dan empty schema down/up sebelum tabel mempunyai history.
4. Aktifkan account-scope policy dan UI bersama; empty grants adalah deny yang dijelaskan. Jangan merilis sebagian enforcement yang masih membiarkan report/download bypass.
5. Forward repair untuk populated schema. down menolak drop scope/access yang telah dipakai atau tercatat audit; jangan drop alias/name yang berisi data. Rollback runtime tidak boleh membuka kembali company-wide finance setelah explicit account grants dipakai; gunakan deny maintenance sampai forward fix tersedia.

Tidak membuat/menerapkan file migration pada tahap audit ini. Migration budget/email tambahan hanya setelah kebutuhan/reuse dan proposal final terbukti; bukan memaksa semua perubahan ke satu migration besar.

## Audit, acceptance dan manual implementasi

Audit: created/updated/deactivated, GL mapping changed, account access changed, assignment/correction, rejected upload/save/stale-context. Reuse signed AuditTrailService, UTC actor/request ID, safe old/new field ids/revision; account number/tokens/PII tidak ditulis. Periksa safe-key allowlist dan authorization read locks. Local operational testing tidak menulis financial fixtures.

Acceptance minimum: seluruh20kasus [matrix](multi-bank-account-test-matrix.md), browser pertama/kedua/5rekening dan 2dari5rights, desktop/mobile mint screenshot, signed audit/immutable snapshots/data preservation, no SAP business writes. Dokumen implementasi harus menguraikan changed files, actual migration/ERD/dictionary, manual dan limits. Usulan perjalanan manual: Admin → Master Rekening Bank → Tambah → pilih company/source/GL/bank/alias/currency → simpan → Admin sah memberi account+company+action rights → operator Upload Manual memilih rekening eksplisit → source identity review/approval → matching/cutoff/report per rekening.

Gate review: setujui temuan dan scope A–D sebelum implementasi Testing sesuai Step11. Pengguna telah mengonfirmasi pembuatan rekening berhasil; diagnosis error create bukan lagi prasyarat terbuka. Verifikasi dropdown terbaru masih diperlukan. Tidak ada deployment Production atau fase baru.
