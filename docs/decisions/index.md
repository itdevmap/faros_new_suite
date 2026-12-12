# Keputusan arsitektur

| Keputusan yang berlaku | Rujukan |
|---|---|
| SAP Service Layer membaca dokumen bisnis. Posting live memerlukan kontrak dan keputusan terpisah | [SAP](../modules/sap.md), [payment](../business-process/payment-workflow.md) |
| Approval FAROS, evidence snapshot dan status provider dipelihara sebagai konsep terpisah. Scope mengikuti company/source dan partisi | [workflow](../business-process/reconciliation-workflow.md), [database](../technical/database.md) |
| Launcher operasional menggunakan satu jalur dan QA dipisah melalui guard. Halaman lama dan snapshot historis diperlakukan sesuai kompatibilitasnya | [konfigurasi](../operations/configuration.md), [bukti konsolidasi](../archive/reviews/environment-consolidation-report.md) |
| Satu halaman utama per domain, dengan provenance untuk arsip dan UAT | [indeks](../README.md), [arsip](../archive/readme.md) |
| Refresh Master Data mengambil CoA melalui queue SAP existing. Snapshot lokal tetap dapat diproses langsung. Discovery menerapkan hak domain masing-masing dan refresh dedicated tidak memulai rekonsiliasi | [Master Data](../modules/master-data.md), [Bukti pengujian](../reviews/permission-coa-discovery-finalization.md) |

Catat keputusan signifikan berikutnya dengan konteks, opsi, pilihan, konsekuensi dan rujukan verifikasi. Riwayat keputusan sebelumnya berada pada [decision log historis](../archive/legacy/decision-log.md).
