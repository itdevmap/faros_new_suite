> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Premium UI redesign — audit, scope dan ownership

Otorisasi: permintaan pengguna “FAROS PREMIUM UI REDESIGN”, hanya Dashboard Keuangan dan Rekonsiliasi Bank. Pengguna menyatakan Phase 1 telah diselesaikan; tidak mengotorisasi Phase 2/RBAC atau implementasi engine bank. Status aktif untuk sesi ini adalah UI redesign terbatas, bukan pengulangan Phase 1.

## Audit sebelum coding

- Laravel 13/Blade, CSS dan JavaScript lokal; tidak ada Tailwind, SPA framework, bundler atau library grafik. Layout `resources/views/layouts/app.blade.php`, CSS `public/css/faros.css`, JS `public/js/faros.js`.
- GET /dashboard dan GET /workspace/{module} memakai auth+active middleware. WorkspaceController merender dashboard kosong dan generic module view. Tidak ada route matching/approval/SAP mutation.
- RBAC granular dan company scope belum diimplementasikan. Akun aktif hanya memperoleh authenticated shell; redesign tidak memberi financial privilege.
- Lima migration foundation existing. Tidak ada finance/reconciliation tables atau engine. Tidak ada migration/DDL/seed yang diperlukan untuk redesign.
- Tidak ada .git di root/git di PATH; gunakan inventory SHA-256 dan backup scoped, jangan mengklaim commit.
- Data sintetis existing: `demo/public/app.js` (KPI, mutasi, AR/AP invoice) dan `demo/data/working_capital_weekly_budget.json` (actual W46, null W47+, cash forecast). Screenshot target memuat angka/tanggal/status ilustratif yang tidak boleh menggantikan aturan data.
- Target visual utama kini `docs/ui-reference/dashboard-premium-green.png` dan `bank-reconciliation-premium-green.png`, sesuai instruksi terbaru. Token mint tetap berlaku. Gambar 08/09 dibaca untuk konsistensi weekly budget; tidak merombak modul Working Capital.

## Ownership

Update hanya `faros-app/app/Http/Controllers/WorkspaceController.php` untuk memilih presentasi dua halaman, `resources/views/workspace/dashboard.blade.php` untuk fallback/premium dispatch, serta feature assertion lama yang sebelumnya mengharuskan kedua halaman kosong (`tests/Feature/FoundationTest.php`).

Baru: `app/Support/PremiumPreview.php` (adapter presentasi lokal, tanpa business service/DB), `resources/data/premium-preview.json` (salinan berprovenance data contoh existing), `resources/views/layouts/premium.blade.php`, `resources/views/workspace/premium/{dashboard,bank}.blade.php`, shared icon partial/component bila diperlukan, `public/css/premium.css`, `public/js/premium.js`, dan targeted feature/browser checks.

Dokumen: update CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG; baru docs/UI_REDESIGN_GUIDE.md, plan ini dan docs/evidence/ui-redesign/2026-11-16/. Helper QA baru scripts/ui-redesign-browser-check.py. Tidak mengambil ownership modul lain, auth, middleware, routes, shared original layout/CSS/JS, config business, model, migration, setup scripts, demo, fixture sumber atau gambar referensi.

## Acceptance criteria dan kontrol

1. Dua halaman merealisasikan sidebar/topbar, lima KPI, komposisi chart/progress/closing/budget/alerts/activity serta panel matching/table/filter/action bar dari dua referensi, bukan perubahan warna saja.
2. Presentasi memakai Blade/CSS/JS existing. Premium layout/CSS/JS dimuat hanya Dashboard/Bank. Login dan modul lain tetap byte-identical; navigasi link ke modul lama tetap bekerja.
3. Preview sintetis hanya local/testing; production tidak mengirim fixture, nama synthetic partner atau angka demo. Badge “SIMULASI LOKAL” dan “SAP belum terhubung” jelas. Actual masa depan tetap null; forecast/cutoff/budget approval tetap berbeda.
4. Filter/pagination/selection/detail tabs/allocation arithmetic hanya simulasi browser, bukan matching engine. Hanya record terpilih yang tampil di panel. Cegah negatif/noninteger/over-allocation/overbank; displayed difference bukan bukti settlement.
5. Aksi approval/review finansial tetap disabled jika layanan/permission belum ada. Simpan skenario UI boleh hanya sessionStorage sintetis dan ditandai lokal, tanpa POST atau perubahan workflow. Tidak ada SAP requests atau financial persistence.
6. Async navigation/refresh punya pending/skeleton, disabled retry selama berjalan, error+retry, empty dan feedback sukses berdasarkan respons nyata. Tidak memakai timer untuk mengklaim backend sukses. Cegah double submission existing logout tetap memakai auth lama.
7. Uji auth/regresi suite existing, local-only preview gate, source/fixture provenance, null variance, scope preservation, browser filtering/no candidates/invalid allocation/partial difference, storage failure, HTTP error/retry, navigation/back, desktop/mobile serta approval disabled. Simpan screenshot before/after aktual dan hasil failures jika ada.

## Rollback dan audit

Backup berkas existing sebelum edit; inventori semua source nonsecret/nonvendor. Rollback hanya frontend/adapter/test/docs milik scope dari salinan awal dan file baru yang tercantum. Verifikasi absolute path sebelum penghapusan, jangan reset workspace atau menimpa pekerjaan lain. Tidak ada rollback DB/SAP. QA memakai akun sintetis sementara pada DB test existing, tanpa migrasi/reset, lalu membersihkan hanya akun/event QA miliknya.

Audit pekerjaan melalui decision/handover, manifest/hash dan evidence. Interaksi alokasi/draft frontend diberi status simulasi dan tidak diklaim audit keuangan immutable. Relasi DB/ERD tidak berubah: hanya alur fixture→adapter→Blade/JSON→browser.
