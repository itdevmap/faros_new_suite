# Navigasi FAROS V3

Sidebar dan pencarian menu memakai daftar dari registry FAROS. Sidebar menampilkan grup yang memiliki sedikitnya satu menu terlihat dan dapat diakses. **Konsolidasi Saldo Bank**, **Working Capital & Budget Mingguan**, dan **Laporan** di grup Analisis Keuangan disembunyikan dari sidebar. Ketiganya tetap dapat dibuka lewat **Cari menu** atau tautan langsung sesuai izin.

| Grup | Urutan menu |
|---|---|
| Utama | Dashboard |
| Rekonsiliasi | Dokumen Bank, Rekonsiliasi Bank, Rekonsiliasi AR, Rekonsiliasi AP, Rekonsiliasi AR/AP - Bank, Closing |
| Konfigurasi & Integrasi | Koneksi SAP & Sync |
| Administrasi & Master Data | Otorisasi & Audit, Master Data |

**Closing** berada setelah Rekonsiliasi AR/AP - Bank pada grup Rekonsiliasi, dengan icon `check-circle` dari registry. URL `/workspace/closing` memakai panel closing dan service pemeriksaan yang sama; bukan implementasi paralel. Label halaman dan active state mengikuti Closing, termasuk ketika membuka catatan tersimpan. Menu terlihat jika terdapat satu BU yang sama dengan seluruh hak baca laporan, dokumen bank, matching bank, AR, dan AP. Hak menutup periode tetap diperiksa terpisah. Picker BU/periode, akses dari lonceng lama, Cari menu, tampilan responsif dan shell existing tetap digunakan. Route Closing ikut normalisasi sumber global dan pencatatan budget tampilan.

Pintasan **Gambar Referensi** disembunyikan dari sidebar. Otorisasi & Audit membuka workspace dengan tab sesuai izin, termasuk Audit Trail. Master Data tetap satu entry dengan tab Bank, Rekening Bank, dan Kartu Kredit. Akses admin dan grant perusahaan menentukan tab yang tampil.

Dokumen Bank memiliki tiga tab utama, **Inbox Masuk**, **Review & Approval**, dan **Riwayat**. Dalam Inbox Masuk, filter **Jenis dokumen** mengganti isi daftar antara Bank dan Kartu Kredit. Upload, detail, dan pemeriksaan PDF atau spreadsheet terbuka dalam dialog. Akses mengikuti izin dokumen. Tautan lama untuk upload, OCR, mapping, dan kartu kredit tetap berlaku.

Header global memuat kontrol sidebar, pilihan perusahaan dan sumber, filter periode jika tersedia, status integrasi, notifikasi, dan profil. Pada layar sempit, tombol Sumber membuka form perusahaan dan sumber yang sama. Pilihan sumber tetap berlaku pada tautan, filter, paginasi, dan aksi melalui mekanisme scope yang sudah dipakai workspace.

Klik avatar untuk membuka profil. Nama akun dan status sesi berada di atas pintasan yang tersedia sesuai izin. Tombol **Keluar dari FAROS** berada di bawah pintasan. Escape menutup panel dan mengembalikan fokus ke avatar.

Sumber [registry modul](../../faros-app/config/faros.php), [resolver navigasi](../../faros-app/app/Support/WorkspaceNavigation.php), [workspace controller](../../faros-app/app/Http/Controllers/WorkspaceController.php), [tab Dokumen Bank](../../faros-app/resources/views/workspace/pages/statement-tabs.blade.php). Lihat [design system](design-system.md) dan [laporan refactoring](global-layout-refactor.md).

Status sidebar ciut/buka disimpan per sesi browser. Refresh browser dan tombol muat ulang workspace mempertahankan ukuran itu sejak render awal. Navigasi antarhalaman membawa status tersebut sebelum shell pengganti ditampilkan. Pada layar sampai 760 px, navigasi tetap memakai offcanvas dengan tombol buka/tutup, backdrop, dan Escape.
