# Database dan evidence

Optimasi request lengkap menambah indeks aditif `audit_entity_action_sequence` pada `audit_events(entity_id, action, sequence)` melalui migrasi `2026_12_24_000001_index_audit_entity_reads`. Ini berbeda dari indeks existing berawalan `action`. Tidak ada kolom, FK, isi evidence atau relasi ERD yang berubah. Statement workflow dan matching memakai indeks bila tersedia dengan predicate serta verifier yang sama. Migrasi baru diuji pada QA; database operasional belum diubah oleh pekerjaan ini. [Deployment, hasil EXPLAIN dan batasan](../reviews/full-request-performance-2026-12-24.md).

Optimasi pembacaan DB server 24 Desember memakai filter run/result di dalam UNION logical records, proyeksi identitas tanpa payload, serta pembacaan audit melalui indeks existing. Tidak ada perubahan schema atau histori. Batas kompatibilitas, pengukuran dingin/hangat dan bukti kesetaraan tersedia pada [audit query dan render](../reviews/db-server-query-performance-2026-12-24.md).

**IMPLEMENTED** dengan MySQL 8, Eloquent dan migrasi. Versi yang sudah terpasang harus diperiksa per deployment.

| Area | Tabel dan relasi |
|---|---|
| Kontrol | Company, users, roles, permissions dan company grant |
| Intake | `statement_imports` → parse run → `bank_statements` → approved snapshot → `bank_transactions` dan statement links |
| Kartu | `credit_card_accounts` → `credit_card_statements` → parse run, transaksi dan approved snapshot |
| SAP | `sap_data_sources` → `sap_sync_runs` → `sap_snapshots` → `sap_snapshot_rows` |
| Rekonsiliasi | Match run/result, reservation dan current state → case → reconciliation snapshot dan allocation. AR/AP juga menyimpan analysis result, settlement dan claim |
| Arsip kandidat | `bank_candidate_archives.bank_match_result_id` → hasil asli; `payload_version_id` → `evidence_payload_versions`. PK `id` sama dengan kandidat historis. Metadata rank/score/eligible/document_type/economic_key/content_hash dipertahankan; `original_cipher_hash` mengikat representasi sebelum pemangkasan, `archived_at` mencatat waktu. Payload terkompresi tidak digunakan sebagai kandidat aktif. |
| Payment | `faros_payment_intents` dan `faros_payment_attempts` menyimpan kontrak/jejak QA atau histori |
| Operasional | Mailbox, fetch run, pesan/lampiran, audit stream, session, cache dan queue sesuai konfigurasi |

Evidence mengikat company, source, partisi, currency dan identitas SAP sesuai domain. Persetujuan menggunakan hash, transaksi serta constraint/trigger sesuai migrasi. Aritmetika nominal memakai desimal. Gunakan akun migrator yang terpisah dan buktikan restore di lingkungan terisolasi.

## Identitas pengguna NIK

Migrasi aditif `2026_12_23_000001_add_nik_to_users` menambahkan kolom berikut tanpa mengisi nomor pengganti pada akun existing.

| Kolom / indeks | Definisi dan fungsi |
|---|---|
| `users.nik` | `VARCHAR(64) NULL`; identitas login, disimpan sebagai teks agar nol di depan utuh. Service menormalisasi trim dan huruf besar. `NULL` berarti belum dipetakan dan email masih dapat digunakan. |
| `users_nik_unique` | Unique index atas `nik`; mencegah dua akun memakai identitas yang sama. Beberapa akun tanpa NIK tetap diperbolehkan. |

PK `users.id` dan seluruh FK role, company grant, session, audit maupun transaksi tetap sama; relasi/ERD existing tidak berubah. NIK bukan FK atau identitas transaksi finansial. Kolom tidak dapat diisi melalui mass assignment umum dan disembunyikan dari serialisasi User. Pemberian NIK saat membuat user berada dalam transaksi database yang sama sehingga penolakan duplikat tidak meninggalkan akun setengah jadi.

Rollback aplikasi harus mempertahankan kolom dan data NIK yang sudah diisi. Jangan menjalankan `migrate:rollback` atau menjatuhkan kolom identitas sebagai rollback UI/autentikasi. [Panduan aktivasi dan verifikasi](../evidence/nik-login/2026-12-24/verification.md).

Untuk run `period` kumulatif, kolom existing `sap_sync_runs.requested_start` memuat tanggal awal yang diminta sebelum perluasan. Kolom tersebut tetap menjadi awal aktivitas untuk mode open-items sebagaimana sebelumnya. Rentang efektif tetap pada `period_start`/`period_end`; idempotensi menggunakan tanggal awal asli sesuai mode. Tidak ada pengubahan snapshot lama atau penambahan tabel untuk perluasan periode.

Sumber [migrasi](../../faros-app/database/migrations), [model](../../faros-app/app/Models) dan [SnapshotEvidence](../../faros-app/app/Services/Reconciliation/SnapshotEvidence.php).

## Identitas aktif dan referensi versi

Migrasi `2026_12_22_000002`–`000004` menambah relasi berikut. Bukti finansial existing tidak dihapus. Detail operasi dan batasan ada di [lifecycle data](../architecture/operational-data-lifecycle.md).

| Tabel / view | Kunci dan arti |
|---|---|
| `sap_document_versions` | PK hash identitas+isi; `source_row_id` FK ke baris fisik asli; unik document_id/version_hash; immutable |
| `sap_current_documents` | PK identitas namespace/object/source_key; FK versi dan last_snapshot; revision naik pada perubahan isi/state; observed_at mencatat ekstraksi |
| `sap_snapshot_row_sets` | PK hash scope+daftar ID berurutan; JSON row_ids, row_count dan object_type; immutable |
| `sap_snapshot_row_links` | PK snapshot/object, FK row_set; setiap snapshot menyimpan membership ringan |
| `sap_snapshot_logical_rows` | View membership bersama ditambah fallback baris legacy; snapshot_id adalah konteks publikasi, row_order mempertahankan urutan asli |
| `ar_document_versions`, `ap_document_versions` | PK scope+fakta hasil; result_id FK physical result asli, scope_hash; immutable |
| `ar_analysis_row_sets`, `ap_analysis_row_sets` | PK hash scope+record_ids; record_count; daftar UUID hasil yang dapat dibagi |
| `ar_analysis_row_links`, `ap_analysis_row_links` | PK analysis_run_id, FK row_set_id; immutable |
| `ar_current_documents`, `ap_current_documents` | PK namespace/currency/family/source_key; FK versi dan observed_run; cutoff serta revision; indeks turunan |
| `ar_logical_document_results`, `ap_logical_document_results` | View result dengan run konteks dan origin_run_id; namespace/source_version/currency harus sama |
| `bank_match_candidate_links` | PK result/candidate, unique result/rank; FK kandidat asli; immutable |
| `bank_logical_match_candidates` | View rank dan result konteks, origin_result_id asli; mutasi, source, versi dan rekening harus sama |

```mermaid
flowchart LR
    S[Snapshot] --> L[Snapshot/object link]
    L --> M[Ordered row set]
    M --> R[Physical SAP version row]
    C[Current document] --> V[Document version]
    V --> R
    A[AR/AP analysis run] --> AL[Analysis membership]
    AL --> AS[Shared result ID set]
    AS --> D[Immutable document result]
    B[Bank result] --> BL[Ranked candidate link]
    BL --> BC[Immutable candidate version]
```

Manifest analysis run dan hasil Bank baru memakai ECV1 inline. Hash tetap dihitung dari JSON logis; legacy encrypted JSON tetap terbaca. Seluruh tabel/view/trigger tersebut harus ikut backup dan restore. Rollback schema setelah reference terisi ditolak; reader lama yang tidak memahami reference/ECV1 tidak dapat digunakan.

## Format payload terkompresi saat publikasi

Payload inline baru memakai `FAROS:ECV1:<plain_bytes>:<ciphertext>`. Isi dipadatkan lossless dengan raw DEFLATE level 9 lalu dienkripsi melalui Laravel; tidak ada base64 tambahan sebelum enkripsi. Shared versions memakai codec yang sama dan pointer `FAROS:EPV1:` tetap berlaku. Pembaca mendukung encrypted JSON lama serta shared encrypted base64/gzip lama. Tidak ada kolom atau tabel baru. Hash dokumen tetap dihitung dari JSON asli, bukan representasi penyimpanannya.

Batas decode inline 20 MiB dan shared 16 MiB tetap terbatas per dokumen. SnapshotEvidence menghitung anggaran dari ukuran plaintext yang dinyatakan atau metadata shared, bukan panjang ciphertext terkompresi. Decoder membatasi output dan memverifikasi kembali panjang hasil; hash serta namespace diperiksa oleh pembaca evidence existing. Header ukuran yang salah gagal tertutup.

Jangan mengembalikan reader versi lama setelah format ECV1 tersimpan. Rollback writer harus tetap mempertahankan reader kompatibel; perbaikan maju lebih aman daripada menulis ulang bukti immutable. Perubahan ini tidak memangkas histori ataupun mereklamasi alokasi disk InnoDB lama.

Migrasi `2026_12_22_000001_archive_excess_bank_candidates` menambah arsip kandidat tanpa mengubah signed results. DELETE kandidat memerlukan rank >5, arsip exact dan named lock maintenance milik koneksi pada schema yang sama. UPDATE kandidat, UPDATE/DELETE arsip dan mutasi result tetap ditolak. Shared versions tetap immutable dan dilindungi FK. Setelah apply, perbaikan maju diperlukan; rollback migrasi ditolak bila arsip terisi. Arsip dan shared versions harus ikut backup database.

Ukuran `information_schema.TABLES` dibaca dengan `information_schema_stats_expiry=0` setelah maintenance. Pisahkan data+indeks dari ukuran fisik tablespace `.ibd`; alokasi bebas InnoDB tidak langsung kembali ke filesystem setelah DELETE. Rebuild online hanya tabel kandidat melalui script capacity memeriksa ruang bebas, identitas/hash baris, definisi tabel dan trigger sebelum/sesudah.
