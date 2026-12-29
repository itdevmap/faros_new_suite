# Dashboard dari mutasi bank

## Scope dan hasil

Permintaan pengguna: ganti Dashboard utama agar hanya membaca uang masuk/keluar bank, per bank dan seluruh bank, tanpa ringkasan AR/AP. Scope source lokal FAROS utama pada branch `merging`. Saat mulai, working tree bersih. Tidak ada commit/push/deploy, migrasi, perubahan `.env`, reset histori atau perintah finansial.

Renderer tunggal `workspace.pages.dashboard` memakai layout, komponen kartu, icon registry, sidebar, header, filter periode dan pemuatan progresif existing. Tiga KPI menjadi uang masuk, uang keluar dan selisihnya; tabel menyajikan agregat per bank serta per rekening. Ringkasan dipisahkan per mata uang. Transfer antar rekening dihitung sebagai arus bruto di kedua rekening. Tidak mengklaim selisih sebagai saldo akhir atau status rekonsiliasi selesai.

`BankMovementDashboard` memvalidasi scope `reports.view` + `bank.statement.view`, perusahaan/sumber/environment/mata uang/periode. Rekening aktif yang diizinkan dibaca bersama dokumen approved yang beririsan dengan rentang. Hash snapshot, sumber dokumen, proof approval dan baris kanonik tetap diverifikasi melalui reader existing. `bankBatch` dipakai hanya untuk pemeriksaan mutasi, tanpa membaca SAP atau hasil matching. Link Matching mengikuti hak perusahaan. Domain yang masih membutuhkan AR/AP di luar Dashboard tetap memakai workflow semula.

Deduplikasi mengikuti fingerprint kanonik existing. Bukti hari yang overlap harus identik; perbedaan ditandai perlu diperiksa. Dokumen atau baris yang gagal verifikasi membuat nilai rekening tersebut unknown, sementara rekening valid lain tetap terlihat. Rekening tanpa dokumen berbeda dari rekening beraktivitas nol. Total parsial ditandai subtotal dengan jumlah rekening tersedia dan cakupan hari. Batas pengaman: periode maksimal 365 hari selisih tanggal, 1.000 rekening, 2.000 dokumen, dan 100.000 mutasi per rekening; hasil tidak dipotong diam-diam.

Jalur `/dashboard` serta pemanggilan Ringkasan tanpa `details` diarahkan ke controller bank yang sama. Pembaca summary Dashboard lama dan polling Bank Difference dikeluarkan dari jalur halaman. Tidak ada dashboard paralel, dependency, chart, queue atau format data bank baru. Sesi pembacaan paralel, pemeriksaan revisi sumber dan error/retry progresif tetap dipakai.

## Verifikasi aktual

- **101 unit tests / 374 assertions lulus**, seluruhnya terisolasi tanpa DB QA. Skenario mencakup hash/namespace/status dokumen salah, canonical amount berubah/hilang, overlap identik/berbeda, nol versus missing, cakupan parsial, transfer bruto, mata uang terpisah, presisi desimal, permission, WIB/future cutoff, sumber stale, shell sebelum data, kegagalan tanpa fallback AR/AP, sesi dan regresi Closing/Temuan/Bank.
- Pint empat file baru/tes terkait dan lint tujuh PHP yang berubah lulus. JavaScript diperiksa sebagai ES module. Controller dan Blade dirender terhadap DB aktif dalam transaksi READ ONLY dengan queue fake, HTTP eksternal dicegah serta audit append/worker launcher disupresi hanya pada harness.
- Kedua fase menghasilkan HTTP 200. Pencatatan query fase shell/isi tidak menemukan pembacaan tabel analisis AR/AP, snapshot SAP, matching maupun alokasi. Jumlah uang masuk/keluar serta jumlah mutasi rekening yang tersedia identik dengan SUM/COUNT kanonik independen pada periode sama. Satu dari enam rekening dalam contoh memiliki dokumen; data bank yang tersedia tetap ditandai parsial.
- Sampel pembacaan ulang lokal: shell 1.140,35 ms / 29 query / SQL 20,84 ms; isi 200,21 ms / 53 query termasuk query pembanding / SQL 52,18 ms. Pembacaan pertama dengan kompilasi Blade sebelumnya sempat 4.640,21 ms dan isi 1.338,26 ms; bukan klaim SLA atau pengukuran HTTP deployment. Seluruh metadata tersanitasi di [measurements.json](../evidence/bank-dashboard/2026-12-29/measurements.json).
- Chrome terisolasi pada 1366, 1024 dan 375 px: shell terlihat sebelum isi, satu GET data, tidak reload, sidebar/header yang sama dipertahankan, tabel tidak menyebabkan overflow halaman, retry 503, penolakan respons sumber lama/navigasi, pesan sesi dipertahankan, tanpa panel AR/AP, tanpa POST finansial dan tanpa error JavaScript. Browser memakai replay tertunda dari HTML native terotorisasi, bukan UAT server. [Hasil](../evidence/bank-dashboard/2026-12-29/browser-results.json).

## File dan pemulihan

Controller: `BankDashboardController`, `WorkspaceController`, `ManagementReportController`. Reader: `BankMovementDashboard`. Presenter: `DashboardPage`. UI: halaman `dashboard`, permission link pada `workspace-header`, `premium-dashboard.css`, `dashboard-page.js`, versi import pada `control-v3.js`. Tes: `BankMovementDashboardTest`, `DashboardProgressiveLoadingTest`. Domain dan handover diperbarui.

Rollback dengan membalik delta source Dashboard beserta tes dan import asset pada delivery ini. Tidak memerlukan perubahan schema atau penghapusan bukti. UAT setelah CI/CD dan performa server tetap belum diverifikasi. Rekening tanpa dokumen tetap memerlukan upload/persetujuan existing; patch tidak mengisi angka atau membuat dokumen baru.
