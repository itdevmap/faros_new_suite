> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Kelanjutan pekerjaan tertunda FAROS — 20 November 2026

Pelaksanaan lanjutan atas instruksi pengguna “jalankan proses yang tertunda”; bukan pembukaan fase baru atau permintaan persetujuan ulang. Scope/ownership/rollback sebelum tindakan: [execution record](pending-continuation-execution-20261120.md). Panduan: [manual](../guides/pending-continuation-20261120.md). Bukti: `docs/evidence/pending-continuation/2026-11-20/`.

## Hasil operasional

- Database lokal MySQL 8 port 3307 kembali dapat diakses. Instance yang sudah mulai berjalan dipertahankan; tidak ada reset/reinstall/duplikasi MySQL. Service MySQL 5.5 port 3306 tidak diubah.
- Tiga worker milik runtime dipulihkan: intake PID2220, rekonsiliasi PID13504, SAP PID26056 pada saat pemulihan. Owner files privat diperbarui dan event `runtime.workers_recovered` ditandatangani dalam audit FAROS. PID harus diverifikasi kembali sebelum penghentian proses.
- Antrean kosong pada pemeriksaan pemulihan. Kegagalan sinkronisasi September–November lama sudah mempunyai run pengganti yang berhasil. Kegagalan jendela Juni–November karena batas halaman tetap merupakan sejarah kegagalan; tidak dipaksa retry atau dianggap lengkap.
- SAP source1/Testing/version3 dapat diakses melalui metadata menggunakan metode existing Login/GET/Logout. Tidak ada HTTP write untuk dokumen bisnis SAP; endpoint Internal Reconciliation koleksi tetap diblokir, keyed GET memerlukan identitas sah. Audit `sap.continuation_probe` disimpan tanpa kredensial/provider payload.
- Aplikasi aktual port8871 dan worker tetap berjalan. Server/browser pengujian sementara ditutup dan identitas QA dinonaktifkan setelah pengujian, dengan audit/history tetap disimpan.

## Perubahan kode dan dampak

`faros-app/app/Services/Reconciliation/ArWorkspace.php` mengurangi scan workflow seluruh dokumen ketika tidak ada filter workflow. Workflow kasus tetap diautentikasi; pemetaan status dihitung untuk baris terlihat dan detail terpilih. Jika filter workflow digunakan, seluruh dokumen tetap ditelusuri dalam batch untuk menentukan ID yang benar. Ringkasan invoice/payment membaca hanya kolom scalar yang diperlukan dalam batch 1.000, setelah verifikasi penuh seluruh indeks dalam transaksi yang sama. Tidak ada cache/bypass verifikasi atau perubahan engine fingerprint.

`faros-app/tests/Feature/ArWorkspaceV2Test.php` menambah regresi filter workflow, detail di luar hasil halaman, dan payment tanpa review. Helpers baru `scripts/pending-*` menjalankan inspeksi terjaga, recovery, probe, fixture/load, profiling, dan browser dengan output pada folder bukti baru. Kredensial aktual dibaca dari stdin tanpa echo dan tidak ditulis ke helper/laporan.

Menu berubah: pembacaan Rekonsiliasi AR. Dampak langsung diuji: Bank–AR link, aturan approval/alokasi, Working Capital receipt guard, isolasi sumber/hak akses, dan UI AR. Tidak ada sweep modul lain. UI/template/CSS tetap utuh dibanding baseline 12 file. Satu migration menambah indeks nonunique `ar_doc_run_scan(ar_analysis_run_id,id)`; kedua schema kini30 migrations/68 tables, tanpa perubahan kolom/relasi/trigger. [Data dictionary indeks](../faros-v2/ar-reconciliation/16-performance-index-dictionary.md). Tidak ada perubahan source configuration, password/role/grant aktual, kebijakan Bank autoapproval atau pengecualian referensi Bank.

Relasi tetap menggunakan model existing:

```mermaid
flowchart LR
  Source[Company + SAP source + environment] --> Snapshot[Immutable SAP snapshot]
  Snapshot --> Analysis[Signed AR analysis + cut-off]
  Analysis --> Result[Immutable AR document index and payload]
  Result --> Workspace[Scoped workspace / aging / summary]
  Result --> Case[Guarded FAROS proposal / case]
  Case --> Claim[Allocation claims / approval snapshot]
  Result --> Exception[Audited exception]
  Claim --> WC[Working Capital receipt protection]
  Bank[Existing Bank allocation] --> Result
```

## Pengujian dan tampilan

31 focused backend tests / 218 assertions PASS, command `php artisan test --filter='ArWorkspaceV2Test|ArUiParityTest'`, exit0,379.63s. Bukti `focused-tests.txt`. Termasuk hak akses dicabut/admin tanpa financial scope, source/cut-off berubah, indeks/claim tampering, duplicate capacity, many-to-many attribution, unknown evidence, signed queue, source isolation, approval, exception/attachment security, Bank–AR link dan Working Capital guard. Tidak ada klaim full-application regression atau UAT bisnis.

Sesudah pemasangan indeks, dua kasus render/status/workflow dijalankan ulang:2PASS/17assertions,22.97s (`post-index-tests.xml`); ini pengulangan dua dari31 kasus, bukan33 kasus unik. Testing migration up/down/up mempertahankan25.114 document results, local up mempertahankan11.065. Runtime DDL ditolak1142; installer terjaga existing digunakan hanya pada proses CLI, tanpa menaikkan hak akun runtime. Percobaan ditolak disimpan sebagai `index-testing-attempt01/02.json`.

Browser aktual menggunakan login normal dan sumber SMA Testing/cut-off18Nov/IDR. Screenshot redacted untuk Dashboard, Incoming Payments, workflow filter (desktop1672×941) dan AR Aging (mobile390×844) ada pada `actual-ui/`. Semua geometry capture menunjukkan `ready=true`, tidak ada horizontal page overflow. Desktop tetap KPI y124/h85, summary y217/h117, main y343/h398, bottom y750/h177. Browser logout normal dan halaman login terkonfirmasi sebelum ditutup. Kemiripan panel terhadap referensi dipertahankan; tidak mengklaim seluruh pixel sama karena data, label, logo/assets existing dan bukti aktual berbeda.

### Kapasitas AR

Data fixture: tepat 15.000 invoice / 7.501 incoming payment / 13 sumber sintetis, customer dan identitas dokumen terisolasi, DocNum sengaja berulang lintas perusahaan. Sepuluh pengguna autentikasi independen mengakses perusahaan masing-masing, 60 respons HTTP. Probe agregat 13 perusahaan dilakukan terpisah oleh satu sesi. PHP server QA sepuluh proses /128MiB per proses untuk menghindari serialisasi satu development server; ini bukan deployment atau sertifikasi Production.

| Run yang benar | Pemeriksaan / HTTP | P50 | P95 | Maksimum | Agregat13 sumber |
|---|---|---:|---:|---:|---:|
| retry-03 sebelum optimasi | 13PASS /60HTTP200 | 3.770s | 4.045s | 4.115s | 20.931s |
| retry-04 proyeksi/batch/workflow | 13PASS /60HTTP200 | 2.508s | 2.644s | 2.720s | 13.845s |
| retry-05 + indeks scan | 13PASS /60HTTP200 | 2.040s | 2.384s | 2.489s | 12.708s |

P95 turun41,1% dan agregat39,3% terhadap baseline. Target arsitektur P95<2s **belum tercapai**. Kapasitas fungsional terbukti untuk workload di atas; target latency dan Production capacity certification tetap terbuka. Mesin lokal4cores/8logical,~7,8GiB RAM dengan kurang dari1GiB free pada pengamatan awal. Tidak mengatribusi seluruh latency ke hardware: full per-request evidence verification, rendering dan database juga berkontribusi. Tidak menjalankan uji10 sesi agregat13 sumber atau menjanjikan SLA.

CLI profile awal20.589s/579queries/6.761sSQL,276queries document-result. Sesudah service saja12.639s/420queries/4.781sSQL,117queries document-result. Verifikasi setiap run tetap~0.64–0.85s pada profiling; total13 sumber mahal karena integritas tetap diperiksa. Rencana query sebelum/sesudah menunjukkan indeks baru digunakan pada batch pertama; beberapa batch selanjutnya tetap memakai PRIMARY. Tidak ada force-index atau perubahan optimizer global untuk mengejar angka benchmark. Bukti fixture/load dan hasil usaha yang gagal tetap dipertahankan.

Percobaan awal dipertahankan: agregat hanya13.846 karena snapshot periode fixture root kalah dari baseline fixture bertanggal akhir lebih baru; ini bukan hasil produksi atau bug aplikasi. Root fixture diperbaiki melalui publikasi snapshot sintetis baru, tidak overwrite snapshot lama. Retry-02 berhenti oleh DNS test guard sebelum fake override diperbaiki pada helper. Retry-03 menjadi baseline fungsional valid. Riwayat percobaan tidak dihapus atau dilabel PASS.

## Pekerjaan yang tetap menunggu bukti/konfigurasi

| Pekerjaan | Status dan penyebab | Tindak lanjut konkret |
|---|---|---|
| Saldo AR historis cut-off18Nov | Belum terbukti:925 invoice open balances dan1.203 payment residuals; bukan nol | Lengkapi baseline historis, aplikasi pembayaran as-of dan cakupan Internal Reconciliation; baca ulang melalui jalur sah lalu validasi Accounting |
| Internal Reconciliation | Coverage tidak exhaustive; hanya keyed GET diizinkan dan metadata relasi tidak menyediakan discovery lengkap | Pemilik SAP menyediakan identitas/cakupan rekonsiliasi resmi; jangan tebak ID atau membuka endpoint terlarang |
| Tanggal aplikasi payment | 1.366 application lines punya field LinkDate, tetapi0 berformat tanggal ISO yang dapat dipakai | Verifikasi kontrak field dan evidence tanggal aplikasi sebelum perhitungan historis |
| Down Payment dan kontrak kompleks | Drawn Down Payment / sumber kompleks belum diverifikasi; tetap review/block sesuai engine | Kontrak dan fixture sumber sah, implementasi terjaga jika diperlukan, lalu focused negative tests |
| 12 sumber perusahaan lain | Hanya satu actual source/company aktif, SMA Testing | Konfigurasi resmi CompanyDB/environment/permission dan UAT data riil tiap sumber |
| Gmail | Menunggu konfigurasi, keputusan eksplisit pengguna | Consent akun di Administrasi Email ketika pemilik siap; tidak ada email terkirim oleh pekerjaan ini |
| Business UAT | Fixture/load/UI tidak membuktikan saldo aktual benar | Accounting/Finance memeriksa data SAP nyata; canonical UAT tidak diubah |
| Target P95<2s / Production load | Final local synthetic P95 2,384s; belum memenuhi target | Optimasi berikutnya membutuhkan desain verifikasi/profiling lanjutan dan pengukuran runtime tujuan; jangan melewati integritas sumber/bukti untuk mengejar target |

Source inspection membuktikan jurnal SAP pertama29April2020 sementara snapshot tersimpan paling awal1Juni2026. Reason counts latest analysis: `PAYMENT_TOTAL_COVERAGE_UNPROVEN`1937,`IR_COVERAGE_NOT_EXHAUSTIVE`925,`CANCELLATION_ASOF_UNPROVEN`12,`DOCUMENT_CONTROL_TOTAL_CONFLICT`6. Latest actual matching tetap1MATCHED/919NEEDS_REVIEW/6DISCREPANCY. Jangan mengatasi kekurangan bukti dengan approval otomatis, mengganti unknown menjadi0, atau menyamakan FAROS matched dengan SAP reconciled.

## Rollback dan audit

Backup service sebelum perubahan ada pada `rollback/ArWorkspace.php.before`; preimage test menyimpan isi sebelum delta baru. Restore hanya delta yang dimiliki setelah current-hash comparison. Rollback schema hanya melepas indeks tambahan melalui `down()` migration tersebut; tidak ada restore/reset data. Jangan menghapus signed snapshot/audit atau memulihkan archive lama di atas pekerjaan baru. Reversal pemulihan proses hanya boleh menghentikan worker yang masih terbukti milik pekerjaan ini, tanpa menyentuh web/MySQL yang sudah berjalan sebelumnya.

Audit chain lokal7703events dan Testing104106events terverifikasi penuh pada consistent read-only transaction setelah pengujian. Event `runtime.pending_continuation_delivered`48ae7ff3-f061-4260-a4a0-9a4b8b6ed68a terautentikasi. Percobaan metadata audit pertama ditolak allowlist sebelum event dibuat; helper diperbaiki memakai field `checksum` yang sah, bukti penolakan disimpan. Bukan bypass audit atau klaim event gagal lulus.

Final health: tiga worker expected command aktif, rekonsiliasi/intake health lulus, malware scanner ready, jobs kosong; satu historical failed job tetap disimpan. Port8871/3307/3306 asli aktif, tidak ada listener8890–8899. Active QA companies/grants0 pada kedua schema. Actual financial counts tetap3cases/3snapshots/221Bankallocations/0ARclaims/settlements/tasks/cashplans; actual5ARanalyses/11.065results tetap. Canonical UAT dan migration original tidak diubah. Manifest, diff, arsip kode dan hash preservation ada pada folder bukti. Tidak ada permintaan approval ulang: pengguna sudah memberi persetujuan tertulis untuk menjalankan pekerjaan bertahap. Konfigurasi dan bukti eksternal yang belum tersedia tetap dilaporkan terbuka.
