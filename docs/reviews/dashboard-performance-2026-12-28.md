# Optimasi pembacaan Dashboard — 28 Desember 2026

Status: **IMPLEMENTED**, diuji terisolasi sebelum diterapkan satu kali ke `faros_new_suite/faros-app`. `faros_new_suite_pak_vian`, Gatekeeper, konfigurasi `.env`, layout, route, permission, nominal dan keputusan finansial tidak diubah.

## Temuan dan cakupan

Dashboard belum ringan walaupun sebagian SQL sebelumnya sudah diperbaiki. Pengukuran native controller/Blade menunjukkan 221 query pada akses pertama dan 159 pada pembacaan berulang. Biaya besar ditemukan pada:

- Pemindaian/materialisasi indeks seluruh histori hasil AR/AP untuk mendapatkan empat kolom identitas.
- Lookup per-ID yang masuk halaman clustered record berisi payload besar ketika indeks identitas existing diawali run/family/source_key.
- Pencarian audit terakhir secara mundur melewati event perusahaan lain dan aggregate publication tanpa hint indeks entity.
- Riwayat workflow, pemeriksaan izin anggota dan pengambilan ulang record audit yang berulang per kasus.
- Fingerprint source tampilan mencakup seluruh Services/Support. Perubahan Dashboard dapat membuat cache AR/AP perlu disiapkan ulang walaupun output finansial tidak berubah.

Acceptance criteria: kurangi pembacaan tersebut, pertahankan hasil dan guard autentikasi/namespace, jangan memulai matching/analisis baru, dan jangan berulang kali membatalkan cache aplikasi aktif selama pengerjaan. Ownership: enam file source yang disebut di bawah, satu metadata konfigurasi, satu migrasi indeks, unit test dan dokumentasi. Pekerjaan lokal lain dipertahankan.

## Implementasi

1. `BoundedEvidenceQuery`: membership run diproses dahulu, lalu identitas diambil dari ID record yang dirujuk. Materialisasi DISTINCT seluruh histori dihapus. Seluruh join namespace origin/context, shared/legacy UNION, urutan dan identitas asli dipertahankan. Indeks opsional `ar_display_identity_lookup` / `ap_display_identity_lookup` mencakup `(id, <module>_analysis_run_id, family, source_key)`; metadata tidak membaca kolom payload. Instalasi yang belum menjalankan migrasi tetap memakai lookup yang benar tanpa hint indeks baru.
2. `DashboardDisplayVersion`: aggregate publication proof memakai indeks entity/action/sequence existing dengan predikat dan hasil digest yang sama.
3. `BankMonitoringProjection`: head audit dibaca dengan MAX(sequence) per perusahaan, lalu record asli diambil dengan predikat action/perusahaan yang sama. Autentikasi signature oleh caller tetap dilakukan. EXPLAIN menunjukkan indeks company/action/sequence dengan `Using index for group-by`.
4. `ManagementReports`: histori workflow dibatch maksimal 50 kasus per query, dalam urutan sequence semula. Setiap event tetap diautentikasi dari raw record lengkap; canonical `ReconciliationWorkflow::integrity` tetap dipanggil untuk setiap kasus. Izin anggota yang sama dibaca sekali dalam transaksi laporan yang sama. Timestamps, SLA, exception, scope dan batas 1.000 kasus dipertahankan.
5. `DashboardSummary`: komponen dibaca dalam satu `BankDisplayReadScope` konsisten, sehingga memo original proof existing dapat digunakan ulang. Audit setelah commit tidak mendahului pekerjaan pembacaan berat. Tidak menambahkan trust cache lintas request atau aksi finansial.
6. `DisplayCodeDependencies` dan `config/display_code_equivalence.php`: fingerprint source yang exact dan lolos parity dipetakan ke token sebelum refactor untuk enam file ini, termasuk pembaca token sendiri. Metadata rilis berada di luar source fingerprint agar tidak membentuk circular hash. Identitas yang tidak dikenal, file baru dan perubahan source selanjutnya tetap menggunakan hash aktual; input, permission dan bukti tetap divalidasi dengan guard existing. Konfigurasi ini hanya kompatibilitas rilis performance yang sama hasilnya. Pemisahan seluruh dependency per modul belum dilakukan.

Perubahan disiapkan di `%TEMP%/faros-dashboard-finish`, bukan diedit berulang pada source aplikasi aktif. Preimage diperiksa sebelum penerapan supaya perubahan pengguna tidak tertimpa. Pemetaan token diverifikasi sama dengan enam file preimage; cache finansial dan proyeksi sumber tidak dihapus. Tidak ada hardcode BU, periode, nominal atau transaksi pada perbaikan aplikasi.

## Database dan deployment

Migrasi `2026_12_28_000003_index_dashboard_document_identities` sudah diterapkan hanya pada DB aktif aplikasi ini. Dua indeks sekunder ditambah dengan `ALGORITHM=INPLACE, LOCK=NONE` dan batas menunggu metadata lock lima detik; session timeout dipulihkan setelah operasi. Pembangunan dua indeks pada pemeriksaan ini selesai sekitar 19 detik. Tidak mengubah tabel/kolom data bisnis, trigger, payload, relasi, ERD atau isi histori; hanya menambah jalur akses indeks.

Deployment lain perlu menjalankan migrasi tersebut melalui alur existing. Jika menggunakan config cache, bangun ulang config cache agar metadata rilis baru terbaca. Tidak perlu menghapus cache proyeksi finansial. Tidak ada perubahan frontend sehingga npm build, screenshot dan visual regression baru tidak diperlukan untuk delivery ini. Seluruh CSS/Blade/JS dipertahankan.

## Verifikasi aktual

- **99 unit tests / 823 assertions lulus** pada source staged, tanpa bootstrap DB QA. Cakupan termasuk query metadata AR/AP dan fallback indeks, enam join namespace, shared/legacy membership, original proof dan penolakan signature salah, kompatibilitas token exact serta invalidasi edit/file baru, regresi algoritma, Closing, findings dan ekspor existing.
- Setelah diterapkan, **16 tests / 92 assertions lulus** untuk perubahan Dashboard dan source fingerprint AR/AP. Identitas analisis AR/AP tetap seperti sebelum refactor; tidak meminta analisis ulang.
- Perbandingan database **READ ONLY**: 352 hasil AR dan 158 hasil AP identik dengan query sebelum perubahan. Tiga kasus workflow beserta tiga exception identik dengan waktu evaluasi yang dibekukan khusus pada pemeriksaan. Head audit dari beberapa perusahaan, action yang ada dan action kosong dibandingkan terhadap query lama dengan hasil identik. Tidak memasukkan fixture ke database operasional.
- EXPLAIN baru: lookup identitas memakai indeks baru, estimasi satu row per ID, `Using index`; tidak ada derived materialisasi indeks seluruh histori pada shared branch. Legacy branch tetap dibatasi run existing.

Pengukuran terakhir pada source yang sudah terpasang, controller asli, middleware konteks sumber dan Blade, dengan bukti/proyeksi existing:

| Pembacaan | Waktu SQL | Controller + Blade + middleware konteks | Status |
| --- | ---: | ---: | --- |
| Pertama proses verifikasi akhir | 163,77 ms | 474,39 ms | HTTP 200 / READY |
| Ulang 1 | 150,28 ms | 353,66 ms | HTTP 200 / READY |
| Ulang 2 | 153,27 ms | 352,46 ms | HTTP 200 / READY |

Query berulang turun 159 → 151. Peak alokasi PHP rangkaian akhir 42 MiB. Panjang HTML tetap 41.937 byte; tidak ada perubahan view.

[Data lengkap, provenance dan rencana eksekusi](../evidence/dashboard-performance/2026-12-28/measurements.json). Baseline pada proses lain tercatat 45,996 detik pada akses pertama lalu 403–408 ms, dan hasil staged antara 338 ms sampai 7,294 detik sebelum indeks baru. Kondisi buffer database/OS tidak dikosongkan atau diseragamkan; jangan menganggap perbedaan first-before dengan final sebagai benchmark cold-start terkontrol atau seluruhnya hasil perubahan kode.

Profiling menggunakan cache tampilan sementara dan transaksi SELECT-only. Pengiriman HTTP eksternal, audit append, queue dan peluncuran worker dinonaktifkan hanya pada profiler; reader asli tetap mengautentikasi bukti. Angka tidak mencakup login/session middleware penuh, jaringan/browser atau waktu tulis audit view. Pengujian browser bersesi operasional dan full cold rebuild snapshot tidak dijalankan. Target 100–200 ms untuk seluruh halaman/cold start belum dijamin.

## Rollback dan batas

Rollback source harus satu paket enam file dan metadata kompatibilitas; gunakan preimage `%TEMP%/faros-dashboard-finish/before` untuk sesi ini dan pertahankan pekerjaan lain. Indeks tambahan aman dipertahankan saat rollback source, karena hanya menambah jalur baca. Jangan reset seluruh working tree, pasangan, histori atau hasil analisis.

Guard immutable, source/version, data scope, period, izin, hash/signature dan status matched/approval tetap berlaku. Pemeriksaan setelah delivery tidak memerlukan matching, API SAP, pengubahan worker atau data finansial. Kunjungan dengan sumber/periode baru atau perubahan data yang sah tetap bisa memerlukan pembacaan baru; perbaikan ini tidak mengubahnya menjadi angka nol atau memakai hasil dari scope lain.
