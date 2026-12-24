# Pemulihan Bank-to-GL dan kartu selisih Matching

23 Desember 2026. Verifikasi operasional dilakukan pada aplikasi 192.168.1.180:8001 yang menggunakan database MariaDB server. Filesystem/runtime aplikasi server belum diakses langsung. CI/CD disebut pengguna, tetapi tidak menjalankan push atau deployment dari task ini.

## Penyebab dan perbaikan

`BankGlOpeningEvidence` memakai hash APP_ENV + host + port + database + snapshot sebagai lokasi sidecar. Keempat completion audit tetap autentik dan empat proof/archive lama tetap sesuai checksum; pergantian koneksi membuat reader mencari folder berbeda. Bukan kehilangan permission. `GlOpeningArchive` baru membaca lokasi current terlebih dahulu, atau menemukan run UUID yang sama di direktori hash arsip lokal. Ciphertext harus sesuai checksum dari audit yang sudah diautentikasi. Payload harus tetap menunjuk direktori arsip aslinya. Reader existing tetap memeriksa company, source, environment, CompanyDB, snapshot/hash, versi sumber, currency, tanggal dan checksum archive.

Tidak ada pengubahan/re-enkripsi proof, update checksum/audit, penulisan ulang snapshot, matching, alokasi, approval, atau request SAP operasional. File current yang ada tetapi rusak ditolak tanpa fallback. Path proof di luar root ditolak, run wajib UUID dan pemindaian direktori dibatasi. File di-hash sebelum dibaca/dekripsi, lalu bytes yang dibaca diperiksa kembali. Key/cache/lease tetap memakai identitas koneksi existing. Pesan untuk bukti tidak valid kini menjelaskan pemulihan storage, bukan pesan umum tentang akses.

Selama HTTP verification ditemukan SQLSTATE HY000/1020 pada audit_streams ketika halaman menulis audit dalam transaksi pembacaan. Default `BankDisplayReadScope` kini tiga percobaan memakai concurrency detector Laravel existing. Seluruh transaksi di-rollback dan dibaca ulang; memo tidak bertahan ke percobaan berikutnya. Guard/integrity error tidak diulang. Uji root transaction membuktikan callback afterCommit hanya berjalan sekali.

Satu statement import hilang pada namespace storage database baru. Salinan asli lokal dipulihkan secara eksklusif (tanpa menimpa target existing), setelah scan evidence dan checksum asli diverifikasi; pembacaan pascapemulihan kembali memeriksa checksum. Tiga statement lainnya sudah sesuai. Tidak ada perubahan record database untuk pemulihan file ini. Lihat `statement-restored.json`.

## Hasil aktual

- `pages-delivery.json`: login normal akun existing, sesi audit terpisah memilih SMA/FAROS Production, hanya GET workspace setelah login/pemilihan sumber. Bank-to-GL HTTP 200 dengan ringkasan dan baris pasangan; Matching HTTP 200 dengan **1/6 rekening punya bukti**. Data kartu yang diperiksa melalui service (`matching-read-final.json`) menunjukkan nominal neto nol dan cakupan **parsial**, bukan enam rekening lengkap. Lima rekening tanpa bukti tidak dipaksa nol.
- `pages.json` dan `pages-final.json` adalah pemeriksaan sebelumnya, termasuk satu Matching 500 saat contention sebelum retry scope ditambahkan, serta pending setelah invalidasi kode/cache. Tidak dipakai sebagai bukti keberhasilan akhir.
- Dashboard tetap mempunyai sampel ringkasan preparing pada audit ini; tidak mengklaim seluruh persiapan dashboard selesai. AR/AP HTTP 200 bukan eksekusi ulang analisis. Tidak ada klaim SLA satu detik atau UAT approval/browser visual lengkap.

## Tes dan keterbatasan

- `delivery-tests.xml`: **18 tes / 64 assertion lulus**: tujuh resolver, tiga integration reader menggunakan signed synthetic sidecar pada QA, enam consistent read-scope, dua root transaction retry. Mencakup relokasi tanpa rewrite/HTTP, corrupt current, checksum palsu, traversal, wrong snapshot hash, corrupt archive, rollback, namespace, izin/fingerprint read scope, afterCommit tunggal dan integrity rejection tanpa retry.
- `final-tests.xml`: perluasan sebelumnya **33 dari 35 lulus**, dua kegagalan existing BankWorkspaceSummaryTest (periode header/pagination dan historical closing fixture). `summary-baseline-tests.xml` memuat preimage reader sebelum task; kedua assertion tetap gagal sama.
- `tests.xml`: eksplorasi awal mencakup fixture mock collector lama yang gagal sebelum reader; dua tes baru saat itu juga bergantung pada collector tersebut. Tes baru kemudian diisolasi ke signed read fixture sesuai scope perbaikan. `baseline-tests.xml` membuktikan dua kegagalan collector yang diuji ulang tetap sama dengan preimage (prepare failed dan expected closing 900000 vs actual -100000). Writer/collector tidak diubah. Full legacy suite belum hijau dan tidak diklaim lulus.
- Pint difokuskan ke class/test baru; PHP lint dan diff check lulus. Tidak ada perubahan schema, dependency, Blade/JS/CSS atau build frontend.

## CI/CD dan storage

Deploy source termasuk class baru dan reader yang berubah. Private storage tidak tercatat di Git. Server perlu memulihkan **seluruh** `storage/app/private/sap-bank-gl/` dengan struktur hash/run asli dan berkas `proof.enc` serta arsip encrypted aslinya. Reader kini tidak perlu mengganti isi proof ketika host/port/nama database berubah. Jika storage server sudah memuat folder lama yang lengkap, reader dapat langsung memakainya; bila tidak ada, CI/CD source saja tidak menciptakan file tersebut.

Rekening koran berada di `storage/app/private/bank-documents/<DB_DATABASE>/`; pulihkan file asli ke namespace target dan cocokkan dengan checksum/scan evidence. Pertahankan kunci enkripsi/signature yang sesuai dengan backup. Jangan membuat APP_KEY baru, mengedit signed metadata, atau menggunakan angka nol sebagai pengganti bukti hilang. Efek pada runtime server belum diverifikasi langsung.

## Rollback

Preimage di `%TEMP%/faros-gl-relocation-before-d5c33fa851d54aa9b810e054fcd21d2f`. Pulihkan hunk reader, read-scope dan pesan; hapus class/test baru hanya jika tidak lagi direferensikan. Tidak perlu rollback database. Pertahankan salinan statement terverifikasi dan arsip asli; jangan menghapus bukti finansial. Task tidak melakukan commit/push.
