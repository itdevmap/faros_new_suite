# Navigasi FAROS V3

Sidebar dan pencarian menu memakai daftar yang sama dari registry FAROS. Hanya grup dengan sedikitnya satu menu yang bisa diakses pengguna yang ditampilkan.

| Grup | Urutan menu |
|---|---|
| Utama | Dashboard |
| Rekonsiliasi | Dokumen Bank, Rekonsiliasi Bank, Rekonsiliasi AR, Rekonsiliasi AP |
| Analisis Keuangan | Working Capital & Budget Mingguan, Laporan |
| Konfigurasi & Integrasi | Koneksi SAP & Sync |
| Administrasi & Master Data | Otorisasi & Audit, Master Data |

Gambar Referensi tetap berada setelah grup terakhir. Otorisasi & Audit membuka workspace dengan tab sesuai izin, termasuk Audit Trail. Master Data tetap satu entry dengan tab Bank, Rekening Bank, dan Kartu Kredit. Akses admin dan grant perusahaan menentukan tab yang tampil.

Dokumen Bank membuka Inbox Masuk sebagai default. Tab berada pada baris tersendiri di bawah kartu ringkasan. Pada halaman Kartu Kredit, baris tab berada di bawah judul halaman. Urutannya **Inbox Masuk**, **Kartu Kredit**, **Upload Manual**, **PDF OCR Review**, **Spreadsheet Mapping**, **Review & Approval**, dan **Riwayat**. Akses tab mengikuti izin dokumen. Tautan lama `Email Inbox` dan `Dokumen Kartu Kredit` tetap bisa dibuka. Sidebar menandai Dokumen Bank sebagai menu aktif pada semua tab.

Header global memuat kontrol sidebar, pilihan perusahaan dan sumber, filter periode jika tersedia, status integrasi, notifikasi, dan profil. Pada layar sempit, tombol Sumber membuka form perusahaan dan sumber yang sama. Pilihan sumber tetap berlaku pada tautan, filter, paginasi, dan aksi melalui mekanisme scope yang sudah dipakai workspace.

Sumber [registry modul](../../faros-app/config/faros.php), [resolver navigasi](../../faros-app/app/Support/WorkspaceNavigation.php), [workspace controller](../../faros-app/app/Http/Controllers/WorkspaceController.php), [tab Dokumen Bank](../../faros-app/resources/views/workspace/pages/statement-tabs.blade.php). Lihat [design system](design-system.md) dan [laporan refactoring](global-layout-refactor.md).
