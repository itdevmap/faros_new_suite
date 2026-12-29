# AR/AP–Bank dan Dashboard — perbaikan 29 Desember 2026

Scope: percepat daftar/pagination modul AR/AP–Bank, jelaskan status saldo dan tindak lanjut, rapikan tampilan; kembalikan Temuan dan Aktivitas pada Dashboard sambil mempertahankan uang masuk/keluar per bank. Penerimaan: nomor referensi lintas bulan tetap ada, saldo tidak dihitung dua kali, pasangan existing tetap utuh, izin/sumber tetap dibatasi, dan tidak ada proses finansial baru saat membuka halaman. Perubahan lokal pada branch kerja; tidak commit/push/deploy.

## Implementasi

- Publikasi penuh dibaca sekali per identitas selama request, dipakai oleh AR/AP dan rekening. Cache hasil terenkripsi existing dipakai ulang untuk filter/pagination. Key mengikat actor, izin, database, namespace dan scope; versi memeriksa baris mutable lengkap, generasi sumber, audit relevan, file dan kode canonical LF. Perubahan data membatalkan cache; event tampilan tidak membangun ulang hasil. Batas ukuran komponen cache tetap berlaku.
- Daftar menampilkan total invoice, outstanding SAP, Open/Closed, relasi dan status penyelesaian. Modal memberi alasan, rincian aplikasi pembayaran serta tautan ke invoice atau Matching existing. Closed + saldo nol + alokasi Bank–GL penuh adalah selesai; Open bersaldo positif tetap perlu pelunasan. Saldo unknown/konflik dan detail yang hilang tidak menjadi nol. DP/CM dan pembayaran tidak dikurangi ulang. Ketiadaan field kas opsional tidak mengubah alokasi penuh menjadi perlu review.
- Pagination/filter memakai satu GET yang mengganti isi workspace. Header/sidebar dan data sebelumnya dipertahankan, respons lama dibuang, kegagalan tidak memindahkan URL ke hasil yang gagal. Modal tetap tanpa request tambahan.
- Dashboard menggunakan KPI bank, tabel per bank/rekening serta dua panel operasional. Feed terpisah memakai OperationalFindings dan histori workflow existing; tautan mengikuti halaman lonceng dan scope. Gagal feed tidak menghalangi angka bank. Tidak menambah KPI AR/AP, tren kas atau weekly budget kembali.

## File

Backend: InvoiceBankWorkspaceController, BankDashboardController; InvoiceBankWorkspace, InvoiceBankExistingPairs, InvoiceBankRelationGraph; InvoiceBankSourceContext, InvoiceBankDisplayCache dan InvoiceBankResolution baru; DashboardActivityPanel baru. Shared BankDisplayResultCache hanya digunakan ulang, tidak diubah.

UI: Blade invoice-bank, dashboard dan partial dashboard-activity; CSS invoice-bank dan premium-dashboard; JavaScript invoice-bank-page, dashboard-page, dashboard-activity serta versi import control-v3. Tes baru: InvoiceBankResolutionTest, InvoiceBankDisplayCacheTest, DashboardActivityPanelTest; penambahan DashboardProgressiveLoadingTest. Panduan modul dan handover diperbarui.

## Verifikasi aktual

- **150 tes / 540 assertion**, suite unit terpilih termasuk saldo, DP, aplikasi bersama, partial/full GL, optional cash, cache reuse/invalidation, pemisahan actor/sumber/izin, periode dan regresi Bank/Closing. Tidak mengakses DB QA.
- Native Laravel/Blade dan DB aktif dalam transaksi **READ ONLY**, HTTP eksternal diblokir, queue/audit write/worker launch diisolasi pada harness. Semua probe HTTP 200, **0 DML**; bukan UAT mutasi produksi.
- AR/AP–Bank: shell 100 ms; cold build 380 query, 3,8–13,5 detik (sebelumnya 811 query); halaman kedua 51 query, 217–232 ms. Cold build masih dipengaruhi ukuran publikasi dan kondisi host. Tidak menjanjikan semua data siap satu detik.
- Dashboard: data bank 52 query, 183 ms; feed 50 query, 225–608 ms. Kedua jalur terpisah.
- Chrome terisolasi pada 1366, 1024 dan 375 px: pagination satu GET, perubahan baris, shell tetap, outstanding/modal, kegagalan pagination mempertahankan data, sumber lama ditolak; Dashboard mempertahankan data bank saat feed gagal dan bisa retry. Tanpa exception JavaScript atau POST finansial, tanpa overflow halaman.
- Pint terarah, lint PHP, syntax ES modules dan diff check. Source memakai aset native; tidak ada package.json/npm build atau PHP static analyzer yang dikonfigurasi.

Bukti tersanitasi di `docs/evidence/invoice-bank/2026-12-29/refinement/`. HTML dan screenshot yang memuat data finansial tetap privat di TEMP. Tidak mengubah schema, .env, API integration, worker, engine matching atau analisis AR/AP lama.

Rollback: balikkan patch refinement (cache, resolution, partial navigation, feed dan pengujian), lalu versi aset. Modul awal dan dashboard bank tetap dapat dipertahankan. Tidak ada rollback database atau histori finansial.
