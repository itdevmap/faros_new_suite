# Refactoring layout global FAROS V3

Tanggal verifikasi 10 Desember 2026.

## A. Arsitektur UI yang diperiksa

FAROS aktif menggunakan Laravel Blade dan template ERP V3 lokal. Workspace utama mewarisi `layouts/dashboard-v3.blade.php`. Shell memuat CSS dari `public/css`, JavaScript dari `public/js`, ikon dari `x-ui.icon`, dan aset brand lokal. JavaScript menangani interaksi shell serta navigasi parsial. Login dan layar pemilihan konteks dapat memakai komponen yang berbeda dari header workspace.

Sebelum refactoring, sidebar memiliki daftar datar dan pencarian menu mempunyai daftar tersendiri. Tombol sidebar diulang pada header halaman. Override CSS per modul menentukan ulang ukuran dan perilaku wrap. Pada 1440 × 900, header global yang diukur berkisar 51–56 px dan header workspace 66–94 px. Pada 390 × 844, header global mencapai 137–181 px dan header workspace 105–130 px pada empat halaman baseline. Keempat sampel mobile gagal pemeriksaan satu baris.

Registry `faros.navigation` sekarang menentukan urutan. `WorkspaceNavigation` meresolusikan route, ikon, status aktif, dan izin. Sidebar serta pencarian menu memakai hasil yang sama. Pengendali workspace tetap menentukan akses halaman dan tab. Tab Kartu Kredit dan Inbox Masuk menandai Dokumen Bank sebagai menu aktif.

## B. Pemetaan sidebar

Semua path workspace menggunakan route bernama `workspace.show`. Tautan yang sudah membawa parameter mode operasional tetap menggunakannya untuk modul terkait. Akses berikut tunduk pada pemeriksaan izin dan scope yang berlaku di pengendali masing-masing.

| Menu | Path | Grup sebelumnya | Grup sekarang | Izin tampilan utama | Status |
|---|---|---|---|---|---|
| Dashboard | `/dashboard` | Daftar datar | Utama | Sesi aktif | Dipertahankan |
| Rekonsiliasi Bank | `/workspace/bank` | Daftar datar | Rekonsiliasi | `bank.match.view` | Dipertahankan |
| Rekonsiliasi AR | `/workspace/ar` | Daftar datar | Rekonsiliasi | `ar.view` | Dipertahankan |
| Rekonsiliasi AP | `/workspace/ap` | Daftar datar | Rekonsiliasi | `ap.view` | Dipertahankan |
| Dokumen Bank | `/workspace/statements` | Daftar datar | Rekonsiliasi | `admin.companies`, `admin.email`, `bank.statement.view`, atau akses dokumen kartu | Dipertahankan |
| Working Capital & Budget Mingguan | `/workspace/working-capital` | Daftar datar | Analisis Keuangan | `working_capital.view` | Dipertahankan |
| Laporan | `/reports` | Daftar datar kondisional | Analisis Keuangan | Setidaknya satu jenis laporan dari `ReportRegistry` | Dipertahankan |
| Koneksi SAP & Sync | `/workspace/sap` | Daftar datar | Konfigurasi & Integrasi | `sap.view` | Dipertahankan |
| Otorisasi & Audit | `/workspace/administration` | Daftar datar | Administrasi & Master Data | Tab yang diizinkan `AdministrationController` | Dipertahankan, Audit Trail tetap tab |
| Master Data | `/workspace/master-data` | Daftar datar | Administrasi & Master Data | Tab yang diizinkan `MasterDataController` | Satu entry di bawah Otorisasi & Audit |
| Gambar Referensi | `#v3-reference-info` | Bagian bawah | Setelah grup terakhir | Sesi aktif | Dipertahankan |

Inbox Masuk (`tab=Email Inbox`) dan Kartu Kredit (`tab=Kartu Kredit`) tersedia melalui tab Dokumen Bank sesuai izin pengguna.

## C. Audit tipografi

Chrome DevTools mengukur computed style dan font yang dirender pada Windows. `--faros-font-sans` mendefinisikan Segoe UI dengan fallback Arial/sans-serif. Sampel yang dapat diperiksa memakai font sistem Segoe UI, Segoe UI Semibold, atau Segoe UI Bold. Sampel browser tidak memuat font eksternal.

| Komponen | Sebelum | Sesudah | Alasan |
|---|---|---|---|
| Judul workspace | 26–30 px, weight 750 pada Dashboard, Dokumen Bank, AR | 21,38–21,6 px pada viewport 1440, weight 700, line-height 1,2, letter-spacing −0,02 em, Segoe UI Bold | Skala judul bersama, ellipsis saat ruang terbatas |
| Menu sidebar | 15–16 px, weight 500, Segoe UI Semibold | 13 px/15,6 px, weight 500, Segoe UI Semibold | Densitas menu konsisten dan ruang untuk label grup |
| Selector global | 12 px, weight 650, Segoe UI Bold | Sampel tetap 12 px/16,8 px, weight 650, Segoe UI Bold | Label sumber tetap terbaca dalam kontrol ringkas |
| Body | Elemen induk 14 px/19,6 px, weight 400 | Elemen induk tetap 14 px/19,6 px. Teks sampel 10–14 px, Segoe UI Regular | Isi halaman mempertahankan hirarki modul |
| Tabel | Sampel header AR 8 px/11,2 px, weight 650 | Header AR terukur 8 px/11,2 px, weight 650, Segoe UI Bold. Nilai angka mewarisi tabular figures | Biarkan skala tabel mengikuti modul dan sejajarkan angka |
| KPI dan nominal | Sampel 21,38–22 px, weight 750, Segoe UI Bold, pengaturan angka default `normal` | Ukuran sampel setara dan `font-variant-numeric: tabular-nums` | Bandingkan nilai finansial secara vertikal |

## D. Audit framework dan template

| Dependensi atau template | Versi dan sumber | Penggunaan aktual | Tindakan |
|---|---|---|---|
| Laravel dan Blade | Laravel 13.42.0 dari `faros-app/composer.lock` | Routing, render, layout dan komponen | Dipertahankan |
| Template FAROS ERP V3 | Blade, CSS dan SVG di repo | Layout aktif, sidebar, ikon, warna, ilustrasi lokal | Disatukan pada shell yang sudah digunakan |
| Vanilla JavaScript | Modul native dari `public/js` | Shell, pergantian halaman dan kontrol workspace | Dipertahankan |
| Bootstrap dan Tailwind | Tidak ditemukan pada manifest atau jalur aset aktif `faros-app` | Tidak dirender oleh shell | Tidak ada perubahan dependensi |
| AdminLTE, CoreUI, Tabler, Metronic | Tidak ditemukan pada jalur aset dan komponen shell | Tidak dirender oleh shell | Tidak ada perubahan dependensi |
| Laravel starter dan Vite | Starter historis berada di luar runtime aktif. `faros-app` tidak mempunyai `package.json`, lockfile npm, atau konfigurasi Vite | CSS dan JavaScript disajikan langsung dari `public` | Pertahankan cara penyajian yang ada |

## E. Perubahan implementasi

- `config/faros.php` dan `app/Support/WorkspaceNavigation.php` menentukan grup, route yang tersedia, menu aktif, serta hasil pencarian yang mengikuti izin. Otorisasi & Audit dan Master Data tetap dua entry berurutan.
- `dashboard-v3.blade.php`, `workspace-sidebar.blade.php`, `workspace-header.blade.php`, dan `workspace/pages/toolbar.blade.php` mengonsolidasikan menu dan header. `workspace-heading-info.blade.php` menyimpan keterangan workspace pada panel informasi yang dapat dibuka dari judul.
- `public/css/workspace-shell.css` menjadi rujukan tinggi header, lebar sidebar, jarak dan kontrol. Header global menggunakan 54 px. Header workspace menggunakan 62 px dan 55 px pada layar sempit. Sidebar memiliki scroll sendiri dan tersedia sebagai panel offcanvas di perangkat sempit.
- `public/js/v3-shell.js` mengelola tombol sidebar, penyimpanan preferensi sesi, panel sumber dan profil, penutupan lewat Escape, dan pemulihan fokus. Form sumber, logout dan filter periode memakai aksi dan pengendali sebelumnya.
- Override geometri yang berulang dibersihkan dari CSS Dashboard, AR, Otorisasi, Dokumen Bank, SAP, Working Capital, Anggaran Mingguan, dan CSS canonical. Penyesuaian sempit membungkus kontrol grafik, form unggah, tombol rekonsiliasi, KPI, dan form SAP agar kontainer tetap masuk viewport. Tab dan tabel lebar tetap dapat digeser pada kontainernya.
- `tests/Feature/WorkspaceNavigationTest.php` melindungi pengelompokan, active state, alias tab Kartu Kredit, kesetaraan pencarian, dan visibilitas berdasarkan akses. Termasuk pembaca yang dapat membuka **Rekening Bank** melalui Master Data dan menerima 403 pada tab **Bank** dan dokumen **Kartu Kredit**.

## F. Hasil verifikasi

| Tes | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|
| Grup sidebar | Menu terbagi berdasarkan fungsi | Lima grup sesuai registry untuk akun dengan izin penuh | PASS |
| Navigasi aktif | Entry sesuai halaman atau tab | Navigasi parsial Dashboard → Kartu Kredit mengaktifkan entry yang tepat. Tes Laravel menguji alias lama, Email Inbox dan Dokumen Bank. | PASS |
| Otorisasi | Visibilitas dan route mengikuti izin | Menu sidebar dan pencarian cocok. Pembaca terbatas hanya mendapat entry sesuai grant dan mendapat 403 pada tab terlarang. | PASS |
| Header global | Satu baris | 54 px pada seluruh 672 kondisi Chrome. Kontrol tetap berfungsi saat judul panjang, sidebar diciutkan, dan viewport menyempit. | PASS |
| Header workspace | Satu baris | 62 px pada desktop dan 55 px pada layar sempit. Panel informasi tetap bisa dibuka. | PASS |
| Responsivitas | Tidak ada overflow horizontal pada body atau overlap di header | 672 kondisi pada 16 render Laravel di Chrome 158. Seluruh pengukuran memenuhi batas lebar konten, tanpa overlap di header. | PASS |
| Interaksi global | Selector, sidebar, modal, dan profil dapat digunakan | Panel sumber, Escape dan fokus, menu profil, form logout, filter periode, modal admin, dan scroll sidebar diperiksa. | PASS |
| Tipografi | Satu keluarga font dan angka tabular | DevTools mengonfirmasi font sistem Segoe UI serta `tabular-nums` pada nominal. | PASS |
| Route dan Blade | Route existing dapat dibuka dan view dapat dikompilasi | 17 tes regresi dengan 1.140 asersi lulus. Render fixture tambahan 1 tes dengan 20 asersi lulus. `route:list` dan kompilasi Blade terisolasi berhasil. | PASS |
| Kompatibilitas aset | Shell berjalan dengan framework existing | Lint JavaScript dan Pint lulus. Chrome mencatat nol exception JavaScript dan nol request ke origin eksternal. | PASS |
| Runtime produksi | UAT pada sesi produksi yang diotorisasi | Pengujian memakai fixture dan aset lokal. | NOT VERIFIED |

Matriks mencakup 1920 × 1080, 1600 × 900, 1440 × 900, 1366 × 768, 1280 × 720, 1024 × 768, 768 × 1024, dan 390 × 844. Skala 100%, 125%, dan 150% disimulasikan melalui CSS viewport dan device scale factor Chrome DevTools Protocol. Sidebar diuji dalam keadaan default dan diciutkan di desktop, dengan interaksi offcanvas di mobile. Browser menerima HTML dari Laravel dengan fixture sintetis dan memuat aset aplikasi lokal melalui loopback. Tes HTTP Laravel memeriksa route, tab, sumber QA, izin akun, dan logout pada database QA terisolasi. UAT browser dengan sesi produksi dan data operasional berstatus **NOT VERIFIED**.

### Bukti sebelum dan sesudah

| Halaman dan viewport | Sebelum | Sesudah |
|---|---|---|
| Dashboard 1440 × 900 | [Tangkapan](../evidence/global-layout-before-dashboard-1440.png) | [Tangkapan](../evidence/global-layout-after-dashboard-1440.png) |
| Dashboard 390 × 844 | [Tangkapan](../evidence/global-layout-before-dashboard-390.png) | [Tangkapan](../evidence/global-layout-after-dashboard-390.png) |
| Rekonsiliasi AR 1440 × 900 | [Tangkapan](../evidence/global-layout-before-ar-1440.png) | [Tangkapan](../evidence/global-layout-after-ar-1440.png) |
| Rekonsiliasi AR 390 × 844 | [Tangkapan](../evidence/global-layout-before-ar-390.png) | [Tangkapan](../evidence/global-layout-after-ar-390.png) |

Bukti data [matriks sebelum](../evidence/global-layout-before-matrix.json) dan [matriks sesudah](../evidence/global-layout-after-matrix.json).

### Verifikasi penempatan tab Dokumen Bank

Chrome memeriksa Dokumen Bank di 1366 dan 390 px. Inbox Masuk terbuka secara default, klik Kartu Kredit membuka tab terkait, dan Dokumen Bank ditandai aktif pada sidebar. Grup Rekonsiliasi menampilkan Dokumen Bank, Rekonsiliasi Bank, Rekonsiliasi AR, dan Rekonsiliasi AP untuk akun QA yang diuji. [Hasil browser](../evidence/dokumen-bank-sidebar/browser-results.json) · [Desktop](../evidence/dokumen-bank-sidebar/dokumen-kartu-kredit-1366.png) · [Mobile](../evidence/dokumen-bank-sidebar/dokumen-kartu-kredit-390.png).

Regresi navigasi, Dokumen Bank, dan Master Data lulus 13 tes dengan 329 asersi pada MySQL QA. Pemeriksaan read-only terhadap Dokumen Bank dengan database operasional menghasilkan HTTP 200.

Posisi tab dikembalikan ke baris tersendiri di bawah kartu ringkasan Dokumen Bank. Pada halaman Kartu Kredit, tab berada di bawah judul. Chrome menampilkan ketujuh tab sekaligus pada 1344 px. Pada 390 px, tab tetap dapat dijangkau dengan gulir horizontal dalam barisnya. Regresi lulus 13 tes dengan 330 asersi. [Hasil browser](../evidence/dokumen-bank-tab-placement/browser-results.json) · [Desktop](../evidence/dokumen-bank-tab-placement/dokumen-bank-1344.png) · [Mobile](../evidence/dokumen-bank-tab-placement/dokumen-bank-390.png).
