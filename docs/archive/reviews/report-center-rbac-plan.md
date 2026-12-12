> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Report Center & Dynamic Roles — scope dan gate

Tanggal: 17 November 2026. Status: DESIGN_READY_FOR_REVIEW (audit/design only, implementation pending).

Otorisasi: lampiran pengguna “CHANGE REQUEST: REPORT CENTER & DYNAMIC ROLE PERMISSIONS”, bagian 10: **“BERHENTI setelah audit dan rancangan jika belum ada approval implementasi.”** Instruksi terbaru ini membatasi pekerjaan sekarang pada audit, rancangan, mockup dan presentasi. Phase02 dan Phase10 sudah diimplementasikan lokal; task ini amendment desain pada keduanya, bukan mengulang fase atau memulai Phase11/SAP Sync.

## Scope dan ownership sebelum penulisan

- Milik task: dokumen `docs/reviews/REPORT_CENTER_RBAC_*`, mockup terisolasi `docs/ui/report-center-rbac/`, evidence `docs/evidence/report-center-rbac/2026-11-17/`, helper audit/render `scripts/report-center-design-*.py`.
- Update terbatas: prepend status terbaru pada `docs/CURRENT_PHASE.md`, `docs/DECISION_LOG.md`, `docs/HANDOVER_LOG.md`; buat `docs/UI_REDESIGN_PLAN.md` yang belum tersedia saat audit. Pertahankan seluruh sejarah dan amendment SAP sesi lain.
- Read-only: seluruh `faros-app/`, schema lokal/Testing, delapan UI diterima, fixtures, referensi. Tidak mengubah kode runtime, migration, akun/grant, credential, atau data finansial. Tidak melakukan HTTP SAP.
- Usulan file aplikasi dalam rencana implementasi adalah ownership masa depan, belum izin mengedit.

## Acceptance criteria

1. Audit rute/middleware/model/pivot/menu/layout/service/migration berdasarkan kode aktual; pisahkan existing, gap dan proposal.
2. Enam tab Laporan, katalog filter/data/permission/export/drilldown dan matriks role dengan company scope; navigasi pengguna hanya menu/tab/tombol.
3. ERD/dictionary minimal additive; kontrol SoD, self-escalation, last Admin, audit dan freshness; tidak menduplikasi tabel.
4. Wireframe dan dua mockup high-fidelity, screenshot desktop/mobile, perbandingan dengan referensi Admin08 serta koreksi visual yang diperlukan. Seluruh angka identitas mockup sintetis dan berlabel SIMULASI.
5. Rencana implementasi bertahap, risiko/rollback, manual rancangan, test matrix dan evidence pemeriksaan desain yang benar-benar dijalankan.
6. SHA sebelum/sesudah memastikan kode aplikasi tidak berubah oleh task ini; status migration dibaca saja. Tidak mengklaim ulang hasil suite lama sebagai test baru.
7. Handover cukup untuk melanjutkan implementasi setelah persetujuan pengguna; berhenti pada gate desain.

## Rollback

Dokumen/mockup/helper baru dapat diarsipkan; kembalikan hanya prepend dokumen milik task menggunakan backup sebelum perubahan dan pemeriksaan hash terbaru agar tidak menimpa sesi lain. Jangan restore seluruh workspace. Tidak ada database rollback, migration, account reset atau SAP rollback karena tidak ada mutasi aplikasi/DB. Tanpa Git executable dan .git, gunakan inventory SHA dan backup dokumen, jangan mengklaim commit.

## Deliverables

- `REPORT_CENTER_RBAC_DESIGN.md`: audit, arsitektur, katalog, matriks, ERD/dictionary, keamanan, change plan dan test/manual rancangan.
- `docs/ui/report-center-rbac/index.html`: review hub; wireframes dan mockup di direktori sama.
- Evidence JSON/PNG per pemeriksaan, source hashes dan migration read-only.
- Dokumen status/decision/handover/UI_REDESIGN_PLAN diperbarui setelah verifikasi.

Gate akhir: persetujuan implementasi scoped CR. Phase11/12, SAP live, Gmail/scanner/UAT nyata dan deployment tetap di luar otorisasi.
