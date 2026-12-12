> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Hasil kelanjutan FAROS setelah VPN terhubung

19 November 2026 WIB. Koneksi dan pembacaan SAP Testing berhasil. Seluruh pekerjaan yang dijalankan tercatat di bawah; penerimaan bisnis dan kesiapan Production tetap **parsial**. Persetujuan tertulis semua fase tetap berlaku, tanpa permintaan approval fase ulang.

## Hasil aktual SMA Testing

- Metadata 12 keluarga objek berhasil diautentikasi. Sumber tetap company1/source1/Testing/version3; namespace CompanyDB tidak diubah dan tidak dicampur Production.
- Oktober: 4.656 record / 8 objek. Rentang 1 September–7 November: 9.865 record / 11 objek; koleksi kosong tetap kosong. Snapshot baru #54e43e72 sudah diverifikasi integritasnya. [Bukti sinkronisasi](../../faros-v2/evidence/vpn-continuation/extended-sync.json).
- 259 transaksi canonical tetap memiliki provenance yang valid. Matching engine2.3 selesai 259/259: 252 NEEDS_REVIEW dan 7 UNMATCHED. [Hasil aktual](../../faros-v2/evidence/vpn-continuation/actual-matching.json).
- 251 kandidat teratas memenuhi hubungan pembayaran–JE, nominal, arah, currency dan tanggal, tetapi referensi bank belum cocok. Satu kandidat tambahan belum memiliki hubungan pembayaran yang terbukti. Tidak ada auto-match yang dipaksakan. [Penjelasan terautentikasi](../../faros-v2/evidence/vpn-continuation/candidate-summary.json).
- Agen tidak membuat draft/approval/alokasi keuangan SMA. Jalur baru **Review Manual ke Draft** tersedia untuk pengguna yang berhak dan telah memeriksa bukti; kasus tetap mengikuti workflow existing.
- Rantai audit local dan Testing diperiksa lengkap. [Local](../../faros-v2/evidence/vpn-continuation/final-local.json), [Testing](../../faros-v2/evidence/vpn-continuation/final-testing.json). Tidak ada SAP business write, direct HANA DML, reset database, perubahan credential atau perubahan TLS.

## Perubahan yang diserahkan

SAP Sync memiliki kelompok opsional Down Payments dan Deposits, tidak dicentang secara default. Key/date berasal dari metadata nyata; kontrol pagination, source version, immutable encrypted snapshot dan GET-only tetap berlaku. Worker SAP dimuat ulang setelah antrean SAP dijeda, koneksi proses ke database local dibuktikan, dan tidak ada job aktif. Worker rekonsiliasi juga dimuat ulang melalui scoped cooperative stop setelah pekerjaan berjalan selesai. Web dan worker intake dipertahankan. Kedua reload memiliki audit teknis bertanda tangan; [health terakhir](../../faros-v2/evidence/vpn-continuation/runtime-health.json).

Monitoring menggunakan tiga index tambahan, query bukti terbaru per entitas dan pembacaan tanggal per chunk terautentikasi. Pemilihan MAX(sequence) tetap menolak replay versi lama yang tanda tangannya sah. Cache60detik bertanda tangan mengikat akun/source/version/period/filter/epoch; tugas dan event asli tetap diperiksa. Cache bukan sumber keputusan finansial. Kalender statement yang belum lengkap menghasilkan unknown/“—”, bukan nol.

Jalur manual khusus hanya mengizinkan kekurangan strong_reference; seluruh constraint lainnya harus terpenuhi. Pengguna wajib mengonfirmasi pemeriksaan bukti. Server menurunkan nominal/GL dari kandidat immutable, mengecek versi, namespace, snapshot, hold, kapasitas dan izin terbaru, lalu memakai draft Bank existing. Pengulangan request idempotent; reviewer melihat penjelasan referensi belum cocok. Bukti signed matching.manual_review_linked mengikat case/result/candidate. Tidak ada algoritma auto-match yang dilonggarkan.

Migrasi000024/000025 hanya menambah3index: **28migrasi dan64tabel** pada kedua schema. [ERD/data dictionary](vpn-continuation-data-model.md). Perubahan: **40berkas source/script**, [daftar+hash/lint](../../faros-v2/evidence/vpn-continuation/source-final.json), [patch](../../faros-v2/evidence/vpn-continuation/implementation.patch), [ZIP](../../faros-v2/evidence/vpn-continuation/changed-source.zip). Baseline rollback berada di source-before.zip.

## Pengujian dan kinerja

Pengujian fokus terbaru: **69PASS / 0FAIL / 1SKIP**, 579assertion. Riwayat unik setelah merge per nama kasus: **522PASS / 0FAIL / 1SKIP**. Ini **bukan** klaim satu full-suite invocation baru. [Provenance per kasus](../../faros-v2/evidence/vpn-continuation/summary.json). Percobaan gagal dipertahankan, termasuk setup fixture dan browser harness; hanya hasil terbaru yang menimpa status kasus yang sama.

Negative checks mencakup source/cut-off/permission/revocation, stale form, hold, reservasi, overapplication, DP unknown, payment/credit double counting, pembayaran masa depan, manipulasi nominal, replay signed state/task lama dan larangan SAP business write. Tidak ada canonical business UAT yang diubah.

OCR Windows nyata lulus. ClamAV nyata memindai PDF/XLSX/CSV bersih dan timeout fail-closed; EICAR tetap SKIP karena fixture ditangani antivirus host, tanpa pengecualian/bypass.

Engine2.3 diukur ulang pada60run/15000transaksi dalam **1023.724detik**, tanpa final allocation. Dataset Testing13perusahaan/60rekening memakai proposal provisional yang sudah ada; ini pengukuran rerun, bukan initial import baru maupun perusahaan/rekening real. Full harness17/17pemeriksaan lulus. [Bukti lengkap](../../faros-v2/evidence/vpn-continuation/benchmark-full/results.json).

HTTP versi akhir,10identitas/sesi/proses PHP terpisah, OPCache, sampel setelah warmup:

|Endpoint|Request|P50 detik|P95 detik|Maks detik|
|---|---:|---:|---:|---:|
|center|20|1.484|1.769|2.28|
|matching|20|0.719|0.903|1.106|
|task_filter|20|1.432|1.791|2.002|

Target warm P95 <2detik pada pengukuran terakhir: **TERCAPAI**. Pengukuran full sebelumnya pernah di bawah2detik; seluruh run tetap tersedia. Cold view terakhir 12.536 detik; cold rebuild sebelumnya 11–15 detik; target first view<2detik dan cache/tab<300ms belum terbukti. Angka ini tidak mensertifikasi shared dev server8871 atau kapasitas Production. [HTTP terakhir](../../faros-v2/evidence/vpn-continuation/benchmark-proof-final/results.json).

[Galeri screenshot](../../faros-v2/evidence/vpn-continuation/screenshots.html): Dashboard, Matching, SAP Sync dan draft manual pada desktop/ponsel. Screenshot sintetis tidak sama dengan business UAT/live saldo. Browser manual memakai login biasa, checkbox wajib dan satu draft Testing dengan nol final allocation. [Bukti browser](../../faros-v2/evidence/vpn-continuation/manual-browser/results.json).

## Pekerjaan yang masih tertahan

1. **Saldo historis AR/AP dan kontrak DP/IR lengkap.** Riwayat sumber dimulai2020, sementara snapshot pilot memiliki window terbatas. Snapshot baru belum menjadi baseline historis lengkap. DP lama, kredit, cancellation/reversal dan internal reconciliation masih memerlukan relasi/periode yang lengkap dan verifikasi bisnis; status unknown tetap dipertahankan. [Diagnostik](../../faros-v2/evidence/vpn-continuation/finance-readiness.json).
2. **Hitungan API SAP tidak dapat dijadikan bukti completeness.** GET JournalEntries Oktober mengembalikan record tetapi count0; seluruh sejarah dilaporkan302, lebih kecil dari2428record Oktober yang benar-benar diekstrak. $count/$inlinecount dan selected/full projection diperiksa. FAROS tidak memakai angka tersebut untuk mengarang opening balance. [Reproduksi terbatas](../../faros-v2/evidence/vpn-continuation/count-investigation.json).
3. **Gmail: menunggu konfigurasi sesuai keputusan pengguna.** Belum ada mailbox terhubung. Pengguna memilih "Catat menunggu konfigurasi"; OAuth/client configuration dan consent Google dikerjakan ketika akun siap. Tidak ada klaim email bank berhasil diambil. [Catatan keputusan](../../faros-v2/evidence/vpn-continuation/gmail-deferred.json).
4. **EICAR, kinerja cold/cache, business UAT dan deployment.** Antivirus host tetap dihormati; cold/cache target belum terbukti; UAT manusia dengan data bisnis dan kapasitas server deployment belum disertifikasi. Production tetap tidak dideploy.

SAP menjelaskan bahwa down payment yang ditarik mengurangi total invoice; jumlah net tersebut tidak boleh dikurangi lagi secara spekulatif. [Dokumentasi SAP](https://help.sap.com/docs/SAP_BUSINESS_ONE/68a2e87fb29941b5bf959a184d9c6727/b4bf718e5c6745aea793eeb57ff8a850.html). Metadata dan GET baru membuktikan ketersediaan field/data, bukan seluruh semantik historis atau saldo akhir.

## Panduan, audit dan rollback

[Panduan pengguna/operasi](vpn-continuation-guide.md), [scope dan acceptance](vpn-continuation-plan.md), [ERD/dictionary](vpn-continuation-data-model.md). Audit tambahan: source.metadata_verified, source.readiness_inspected, source.history_inspected, sap.worker_reloaded, matching.worker_reloaded, matching.manual_review_linked; audit parsing/sync/matching/case/permission existing tetap berlaku. Penolakan aksi memakai matching.action_refused/access.denied. Monitoring view tetap diaudit per request.

Rollback menonaktifkan fitur terkait dan memulihkan hanya source milik task setelah mencocokkan hash, dengan seluruh snapshot/audit/case/reservation tetap disimpan. Pulihkan kode yang memakai index hint sebelum menjatuhkan index; lebih aman mempertahankan index additive. Jangan migration fresh/reset atau menghapus history untuk membuka kapasitas. Worker yang dihentikan hanya yang identitas/koneksi/keadaannya dibuktikan; antrean SAP selalu di-resume. Bukti lama B1–B8 tetap historis, bukan status setelah VPN.
