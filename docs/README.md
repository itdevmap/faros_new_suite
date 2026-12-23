# Dokumentasi FAROS

Baca [README](../README.md) untuk mulai. Tabel ini menunjuk referensi utama per domain. Catatan terdahulu tersedia dalam [arsip](archive/readme.md). Artefak verifikasi dan berkas yang dikonsumsi tooling memiliki lokasi sendiri.

| Domain | Referensi utama |
|---|---|
| Arsitektur dan integrasi | [Arsitektur sistem](architecture/system-overview.md) |
| Data aktif dan histori | [Versi bersama dan lifecycle rekonsiliasi](architecture/operational-data-lifecycle.md) |
| Dashboard, laporan, Working Capital | [Dashboard](modules/dashboard.md), [Working Capital](modules/working-capital.md) |
| Rekonsiliasi | [Bank](modules/bank-reconciliation.md), [AR](modules/ar-reconciliation.md), [AP](modules/ap-reconciliation.md) |
| Dokumen dan inbox | [Rekening koran](modules/bank-statements.md), [Kartu Kredit](modules/credit-cards.md), [Gmail](modules/email.md) |
| Koneksi, master, admin | [SAP](modules/sap.md), [Master Data](modules/master-data.md), [Otorisasi & Audit](modules/authorization-audit.md) |
| Bukti permission dan CoA | [Inventaris & matriks role](reviews/faros-permission-inventory.md), [Finalisasi Account Discovery](reviews/permission-coa-discovery-finalization.md) |
| Proses lintas modul | [Matching dan rekonsiliasi](business-process/reconciliation-workflow.md), [Pembayaran dan fingerprint](business-process/payment-workflow.md), [Sinkronisasi](business-process/data-synchronization.md) |
| Teknis | [Database](technical/database.md), [HTTP dan service](technical/api-and-services.md), [Jobs dan scheduler](technical/background-jobs.md), [Keamanan](technical/security.md) |
| UI/UX | [Navigasi](ui-ux/navigation.md), [Design system dan komponen](ui-ux/design-system.md), [Refactoring layout global](ui-ux/global-layout-refactor.md) |
| Panduan video | [Dokumen Bank dan Rekonsiliasi Bank, AR, serta AP](guides/panduan-video-faros/README.md) |
| Operasi | [Instalasi](operations/installation.md), [Konfigurasi](operations/configuration.md), [Deployment dan maintenance](operations/deployment.md), [Troubleshooting](operations/troubleshooting.md) |
| Pengembangan | [Workflow dan standar](development/development-guide.md), [Tes dan UAT](development/testing.md) |
| Tata kelola | [Keputusan arsitektur](decisions/index.md), [Roadmap](roadmap/index.md), [Changelog](changelog/index.md) |

## Status

- **IMPLEMENTED** berarti jalur tersedia pada source yang diperiksa.
- **PARTIALLY IMPLEMENTED** berarti cakupan dibatasi oleh data, skenario, atau mode yang disebutkan.
- **PLANNED** berarti menunggu keputusan atau prasyarat.
- **DEPRECATED** berarti referensi lama dipertahankan untuk histori atau kompatibilitas.
- **NOT VERIFIED** berarti belum ada bukti untuk runtime, provider, atau cakupan yang dinyatakan.

## Pemeliharaan dokumentasi

Perbarui halaman domain ketika route, data, perilaku, atau prosedur operasi berubah. Bedakan pemeriksaan source, fixture QA dan UAT live. Catat keputusan arsitektur signifikan di [keputusan](decisions/index.md) dan perubahan rilis signifikan di [changelog](changelog/index.md). Setelah planning selesai, gabungkan hasilnya ke halaman domain dan simpan bukti yang masih dibutuhkan. Gunakan nama lowercase kebab-case dan link relatif. Jaga dokumen yang dikonsumsi tooling pada path yang dibutuhkan. Simpan credential dan PII di luar dokumentasi.
