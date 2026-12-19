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

Dokumen Bank memiliki tiga tab utama, **Inbox Masuk**, **Review & Approval**, dan **Riwayat**. Dalam Inbox Masuk, filter **Jenis dokumen** mengganti isi daftar antara Bank dan Kartu Kredit. Upload, detail, dan pemeriksaan PDF atau spreadsheet terbuka dalam dialog. Akses mengikuti izin dokumen. Tautan lama untuk upload, OCR, mapping, dan kartu kredit tetap berlaku.

Header global memuat kontrol sidebar, pilihan perusahaan dan sumber, filter periode jika tersedia, status integrasi, notifikasi, dan profil. Pada layar sempit, tombol Sumber membuka form perusahaan dan sumber yang sama. Pilihan sumber tetap berlaku pada tautan, filter, paginasi, dan aksi melalui mekanisme scope yang sudah dipakai workspace.

Sumber [registry modul](../../faros-app/config/faros.php), [resolver navigasi](../../faros-app/app/Support/WorkspaceNavigation.php), [workspace controller](../../faros-app/app/Http/Controllers/WorkspaceController.php), [tab Dokumen Bank](../../faros-app/resources/views/workspace/pages/statement-tabs.blade.php). Lihat [design system](design-system.md) dan [laporan refactoring](global-layout-refactor.md).
