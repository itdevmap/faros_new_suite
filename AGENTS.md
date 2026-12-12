# Instruksi kerja FAROS

## Muat konteks sesuai tugas

1. Baca [indeks dokumentasi](docs/README.md) dan pilih halaman domain yang terdampak. Untuk lintas modul, mulai dari [arsitektur](docs/architecture/system-overview.md). Lihat [roadmap](docs/roadmap/index.md) bila tugas menyentuh gate fase. Buka arsip hanya untuk keputusan atau evidence yang diperlukan.
2. Periksa status Git, migrasi dan jalur yang terdampak. Pertahankan pekerjaan yang sudah ada. Catat scope, file ownership, acceptance criteria dan rollback sebelum coding. Kerjakan satu fase aktif dan lewati gate berikut hanya dengan persetujuan tertulis.
3. Uji menu yang berubah, menu terkait, dan kasus negatif yang relevan. Perluas cakupan bila dependensi, kegagalan atau risiko konkret mengharuskan. Catat scope, hasil aktual, evidence dan batasan pada handover.

## Aturan teknis dan bisnis

- SAP Service Layer bersifat read-only untuk dokumen bisnis. Operasi session Login/Logout diperbolehkan. Jangan create, update, delete dokumen SAP atau melakukan DML langsung. Tindakan Reconcile menyimpan state FAROS. Pelihara pemisahan antara approval, evidence provider dan snapshot selesai.
- Scope mengikuti `company_id`, `sap_data_source_id`, `environment`, dan `company_db` sesuai domain. Pisahkan QA, histori dan data operasional. Cegah data sintetis masuk Production. Laporkan fixture, mock, dan pemeriksaan live sesuai cakupannya.
- Lindungi credential, token dan PII. Terapkan permission pada route, service dan query. Pertahankan uji negatif untuk double counting, cutoff, approval dan akses. Jangan gunakan kontrak proyek lain sebagai kebijakan FAROS.
- Ikuti [design system FAROS V3](docs/ui-ux/design-system.md). Gunakan mint-green, tab yang dikelompokkan, loading state, pagination, filter server, confidence yang bisa dijelaskan dan label aksesibel. Pertahankan identitas FAROS. Untuk Working Capital, jaga Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast dan Funding Holding sebagai fungsi berbeda, dengan cut-off dan approval yang terbukti. Saat mengubah desain terkait, baca [panduan](docs/modules/working-capital.md), [design review lama](docs/archive/architecture/weekly-budget-design.md), [aset desain](assets/ui) dan [fixture](faros-app/tests/Fixtures/design) yang relevan.

## Evidence dan handover

Pada akhir delivery fase, catat file berubah, dampak migrasi, audit trail, hasil tes, batasan, panduan pengguna, relasi/ERD dan data dictionary bila schema berubah, screenshot jika jalur visual terdampak, serta handover dan persetujuan gate yang relevan. Bedakan hasil yang benar-benar dijalankan dan pekerjaan yang masih terbuka. Perbarui dokumen domain melalui [panduan pengembangan](docs/development/development-guide.md).

Untuk “checklist pengujian”, ikuti [alur UAT dan provenance](docs/development/testing.md). Pertahankan revision, status per menu, ID gagal/terblokir, dan histori. Satu sesi browser berbagi global source. Gunakan sesi terpisah untuk scope berbeda. Pelaporan UAT tidak memberi kewenangan untuk mengubah finansial, membuat approval atau membuka fase baru.
