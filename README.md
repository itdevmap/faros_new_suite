# FAROS New Suite

FAROS membaca bukti bank dan SAP Business One untuk rekonsiliasi Bank, AR, dan AP. Aplikasi juga mengelola rekening koran, kartu kredit, inbox Gmail, Working Capital, laporan, master data, serta persetujuan dan audit.

## Mulai

Stack aplikasi adalah Laravel, Blade, PHP, MySQL 8, CSS dan JavaScript. Untuk checkout baru, ikuti [instalasi](docs/operations/installation.md). Pada Windows yang sudah dikonfigurasi, jalankan dari root FAROS.

```powershell
powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Buka `http://127.0.0.1:8871`. Launcher memakai konfigurasi privat aplikasi dan bind loopback. SAP digunakan untuk membaca dokumen bisnis. Simulasi payment IP/OP dibatasi ke QA.

Dashboard Keuangan, Konsolidasi Saldo Bank dan Temuan membaca bukti lokal langsung serta memakai cache tanpa menunggu worker tampilan. Worker tetap diperlukan untuk menghasilkan data baru melalui intake, sinkronisasi SAP, matching dan analisis AR/AP. Lihat [dashboard](docs/modules/dashboard.md) dan [rekonsiliasi bank](docs/modules/bank-reconciliation.md).

Optimasi DB server membatasi query histori sejak cabang UNION, membaca metadata tanpa payload besar dan menggabungkan pemeriksaan izin menu. Pengukuran, hasil 123 tes regresi serta batas akses pertama tersedia pada [audit query dan render 24 Desember](docs/reviews/db-server-query-performance-2026-12-24.md).

Optimasi request lengkap berikutnya mencakup ringkasan native Dashboard, pembacaan audit berindeks, reuse fingerprint dalam request, dan navigasi seluruh workspace. [Hasil HTTP/browser, migrasi indeks dan batas akses pertama](docs/reviews/full-request-performance-2026-12-24.md) membedakan waktu tampil dari kesiapan bukti dan pengujian server produksi.

Login menggunakan **NIK dan password**. Administrator mengisi NIK asli melalui **Otorisasi & Audit → Pengguna → Atur NIK**; akun yang NIK-nya belum diisi masih dapat menggunakan email sementara. Lihat [panduan akun dan login](docs/modules/authorization-audit.md).

| Direktori | Isi |
|---|---|
| [faros-app](faros-app) | Source Laravel, Blade, database dan tes |
| [docs](docs/README.md) | Panduan modul, arsitektur, operasi dan pengembangan |
| [scripts](scripts) | Utilitas setup, pengujian dan evidence |
| [docs/archive](docs/archive/readme.md) | Histori dan peta perpindahan dokumen |
