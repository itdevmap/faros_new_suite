> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS Premium UI V3 — rencana perubahan aktif

17 November 2026 · `CR_REPORT_CENTER_RBAC_LOCAL_DELIVERY_READY_FOR_REVIEW`.

UI01–08 telah diterima, Phase02–10 diimplementasikan lokal. Dokumen ini indeks baru untuk change request **Report Center & Dynamic Role Permissions**; bukan mengulang delapan UI atau membuka Phase11. Pengguna kemudian memberi approval tertulis "jalankan A-E". A-E selesai lokal:361tes/4103assertion PASS, browser64/0,30PNG. Tidak ada fase selanjutnya yang dibuka. Gate design-only di bawah adalah sejarah, bukan larangan implementasi saat ini.

Lihat [delivery aktif](../reviews/report-center-rbac-delivery.md), [manual](../guides/user-manual-report-center-roles.md), [arsitektur/ERD](../reviews/report-center-rbac-architecture.md), [changed files](../reviews/report-center-rbac-changed-files.md), [perbandingan implementasi](../../evidence/cr-reports-rbac/2026-11-17/comparison.html). Tidak melanjutkan Phase11/12/Production.

## Paket rancangan historis

- [Scope/ownership/acceptance/rollback](../reviews/report-center-rbac-plan.md).
- [Audit, katalog laporan, menu, permission matrix, ERD/dictionary, manual draft dan test plan](../reviews/report-center-rbac-design.md).
- [Instruksi pengguna tersimpan](../reviews/report-center-rbac-request.md).
- [Review visual, evidence dan daftar file](../reviews/report-center-rbac-review.md).
- [Hub mockup](../../ui/report-center-rbac/index.html), [wireframe](../../ui/report-center-rbac/wireframes.html), [Laporan](../../ui/report-center-rbac/reports.html), [Role Management](../../ui/report-center-rbac/roles.html), [perbandingan Admin08](../../ui/report-center-rbac/comparison.html).

## Setelah approval tertulis

1. A — Menu Laporan/enam tab, granular report registry/adapters, authenticated capture kind, compatibility lama, query scope dan loading/empty/error states. Tidak hanya menambahkan link ke endpoint all-module.
2. B — Melengkapi Admin existing: tujuh tab, metadata role, menu/action matrix, effective company scope dan guard semua jalur self-escalation.
3. C — Approval Matrix versioned sebagai tambahan pembatasan hard policy. Aktivasi ditahan sampai binding/negative tests lolos; tetap tiga aktor. Tidak mengganti financial business rules.
4. D — Export XLSX/PDF asli/print privat dengan izin terpisah, evidence identik snapshot, reauthorization/expiry/no-store; CSV legacy dipertahankan.
5. E — Regression/backend negatives/browser/manual/handover dan user review.

Migrasi **baru diusulkan**, belum dibuat/dijalankan: description+revision roles; report_kind+schema_version management_reports; empat tabel approval workflow/version/steps/typed bindings. Schema lama/history/audit/finance tidak dihapus. Metadata laporan diperlukan untuk menjaga batas hak capture per jenis, bukan mengubah perhitungan keuangan. Proposal detail harus dibaca sebelum menulis migration.

## Batasan desain sekarang

Seluruh mockup standalone, sintetis dan ditandai SIMULASI. Tombol proses/export/mutasi disabled, tab dan pilihan state hanya demonstrasi desain. Tidak ada fitur baru di aplikasi yang dapat digunakan sekarang. Source aplikasi270 file diperiksa SHA, schema lokal/Testing15 migration dibaca saja; final evidence pada review. Phase11/12, SAP live sync, Gmail/scanner/UAT eksternal dan Production deployment tetap di luar scope.

User journey laporan sesudah implementasi: Sidebar **Laporan** → tab berizin → filter → preview/detail → snapshot/riwayat → export sesuai permission. Manual tidak meminta mengetik URL teknis. Accepted Dashboard/Bank/AR/AP/WC/SAP/Statement dan auth existing dipertahankan.
