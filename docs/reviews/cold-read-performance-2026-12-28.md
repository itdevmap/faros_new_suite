# Cold reads: Dokumen Bank, Bank, AR, AP dan Dashboard ? 28 Desember 2026

Status: optimasi diimplementasikan; target satu detik untuk seluruh cold start **belum tercapai**. Closing dan layout tidak termasuk perubahan ini.

## Temuan dan perubahan

- Baseline controller/Blade asli menunjukkan Matching Bank 155,34 detik saat proyeksi sumber kosong. Query ukuran snapshot menggabungkan manifest JSON dengan payload besar. `SnapshotPayloadBudget` kini membaca metadata maksimal 256 ID per batch, memakai indeks ukuran tersimpan, dan mempertahankan guard plaintext, ciphertext, referensi hilang serta pemeriksaan lengkap setiap dokumen/hash publikasi.
- Indeks `audit_entity_action_sequence` yang sudah ada pada source belum terpasang di DB aktif. Migrasi khususnya berhasil dipasang setelah satu percobaan awal gagal cepat karena metadata lock. Tidak ada pemaksaan lock atau penghapusan transaksi.
- Pencarian perubahan terakhir pada Temuan menyisir indeks sequence secara terbalik. Kini menggunakan MAX pada indeks perusahaan/action/sequence, dengan predikat yang sama. Fingerprint AR/AP dan cabang audit Dashboard memakai indeks tersebut juga.
- Query aktivitas AR mencapai 54,58 detik. `DocumentWorkspaceActivity` membatasi lima event per jenis dokumen melalui parent source dan indeks entity; mengambil lima terbaru gabungan dan mengautentikasi record aslinya. Definisi aktivitas, company/source scope dan relasi tetap sama.
- Urutan kandidat Bank-to-GL dibaca berkelompok: 105 query menjadi satu pada data pengujian. Signature, hash, kandidat kosong dan urutan tetap diperiksa. Memo hanya berada dalam transaksi tampilan konsisten dan terhapus saat ada write; command di luar scope tetap membaca link terbaru.
- `EvidencePayloadStore::prime` tidak mengambil ciphertext yang sudah ada dalam cache job/request. Batas cache lama tetap dipertahankan.
- Supervisor SAP dan rekonsiliasi kini memeriksa pekerjaan siap sebelum menyalakan child PHP. Child berhenti saat antrean kosong. Worker matching/display/dashboard mempertahankan pola yang sama. Batas aman decoder 512 MiB tidak diturunkan: angka ini batas, bukan alokasi RAM tetap. Tidak menambahkan polling RAM OS atau dependency.
- `faros:ui:warm` berhasil dijalankan untuk template aplikasi/pagination.

## Pengukuran akhir

Controller dan Blade asli, satu proses PHP baru, proyeksi sumber terenkripsi dan template kompilasi dari pemeriksaan sebelumnya dipertahankan. Buffer DB remote tidak dikosongkan. Pembacaan pertama per halaman berikut **bukan** rebuild seluruh snapshot dari cache kosong.

| Tampilan | Pembacaan pertama | Diulang | Status akhir |
|---|---:|---:|---|
| Dokumen Bank / Inbox | 0,83 dtk | 0,09 dtk | READY |
| Bank / Matching | 17,57 dtk | 0,47 dtk | READY |
| Bank / Bank-to-GL | 7,69 dtk | 0,49 dtk | READY |
| Bank / Temuan | 4,46 dtk | 0,09 dtk | READY |
| AR | 6,07 dtk | 0,21 dtk | READY |
| AP | 2,05 dtk | 0,20 dtk | READY |
| Dashboard | 3,17 dtk | 0,44 dtk | READY |

Puncak memori PHP pada rangkaian akhir 60 MiB; ini pengukuran pembacaan tampilan, bukan batas/puncak sync dan analisis finansial. Supervisor yang sudah hidup terukur sekitar 3?7 MiB working set sebelum reload. Host memiliki sekitar 3,85 GiB RAM dengan sisa 0,38 GiB saat diperiksa.

Rebuild proyeksi sumber yang benar-benar kosong masih memerlukan pembacaan dan autentikasi seluruh snapshot; selama investigasi terukur 69?115 detik. Waktu ini belum diselesaikan menjadi satu detik. Indeks ukuran tidak menggantikan pemeriksaan asli tersebut. Jangan mengosongkan cache proyeksi finansial saat deployment hanya untuk memperbarui tampilan.

[Bukti angka tersanitasi](../evidence/cold-read-optimization/2026-12-28/measurements.json).

## Schema dan deployment

Tiga migrasi indeks terpasang pada DB aktif:

1. `2026_12_24_000001_index_audit_entity_reads` ? indeks entity/action/sequence yang sebelumnya pending.
2. `2026_12_28_000001_index_evidence_payload_read_sizes` ? `evidence_payload_versions.read_stored_bytes`, BIGINT UNSIGNED virtual = OCTET_LENGTH(payload), dan indeks `(id, plain_bytes, read_stored_bytes)`. Kolom ini metadata turunan; ciphertext, hash dan relasi tidak berubah. EXPLAIN terverifikasi memakai `evidence_payload_read_sizes` dengan `Using index`.
3. `2026_12_28_000002_index_company_audit_read_versions` ? indeks audit `(company_id, action, sequence)`.

Pada server CI/CD, terapkan migrasi dengan akun migrator dan kompilasi `php artisan faros:ui:warm`; source saja tidak memasang indeks. Reader mempunyai fallback ketika indeks belum tersedia. Pertahankan private storage/cache yang dibutuhkan. Reload supervisor secara kooperatif setelah pekerjaan berjalan selesai supaya source baru terbaca. Tidak perlu mengulang matching, analisis atau sync hanya untuk deployment perubahan ini.

Rollback source harus terbatas pada perubahan optimasi ini; pertahankan pekerjaan lokal sebelumnya. Indeks aditif dapat dibiarkan terpasang saat rollback source. Down migration hanya menghapus indeks/kolom turunan terkait, tidak menyentuh data bukti.

## Verifikasi dan batasan

- 48 unit test murni, 162 assertion lulus; tidak mengakses DB QA. Mencakup sentinel referensi hilang, guard ukuran asli, fallback indeks, reuse ciphertext, antrean idle, urutan kandidat dan pembacaan fresh command.
- PHP lint lulus pada seluruh PHP yang diubah untuk optimasi; Pint lulus pada file baru dan file berformat standar yang diperiksa.
- Semua tujuh jalur tampilan di tabel mengembalikan HTTP 200 dan READY pada rangkaian akhir. Query Bank-to-GL turun dari 250/252 menjadi 146 pada rangkaian tersebut.
- Fixture lifecycle supervisor disesuaikan agar mensimulasikan antrean siap; feature suite berbasis QA tidak dijalankan sesuai batas tugas.
- Tidak menjalankan matching/analisis, mengganti pasangan, menghapus snapshot/histori, mengubah periode aktif, UI, .env, credential atau dependency. Tidak ada perubahan frontend sehingga npm build/visual redesign tidak diperlukan.

## Runtime aktif setelah perubahan

Kelima supervisor dimuat ulang secara kooperatif hanya setelah antrean terverifikasi kosong dan tidak ada pekerjaan sibuk; semuanya kembali idle. Satu job native `WarmBankWorkspaceProjection` untuk sumber/rekening yang diperiksa kemudian selesai dengan event persiapan yang terautentikasi, antrean tampilan kosong dan nol failed job baru. Job ini hanya mempersiapkan bacaan, tidak menjalankan matching/analisis atau mengganti alokasi.

Pemeriksaan READ ONLY berikutnya pada cache aplikasi aktif (bukan cache isolasi profiler) berhasil membaca proyeksi GL Bank dan bukti `forAllocation(..., defer: true)` dalam **597,37 ms**, puncak PHP **38 MiB**, status READY. Ini bukti baca siap setelah persiapan, bukan klaim rebuild snapshot kosong kurang dari satu detik. Working set supervisor baru setelah reload sekitar 19?25 MiB per proses; child persiapan saat sibuk sempat terukur sekitar 74 MiB dan dilepas setelah antrean kosong. Angka working set bergantung paging OS; jangan membandingkan supervisor yang baru dimuat dengan proses lama yang sudah dipaging keluar.
