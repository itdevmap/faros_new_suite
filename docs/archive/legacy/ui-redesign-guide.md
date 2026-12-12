> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- WC_WEEKLY_WORKSPACE_DELIVERED_20261123 -->
23 November2026 — Working Capital operational weekly workspace now implements all9tabs on existing FAROS Blade/vanilla modules, light mint theme and retained shell. Exact manifest, per-tab images/paired comparisons and responsive fixes: docs/working-capital/visual-verification.md. Ringkasan final/Laporan final references were not supplied; no pixel-perfect claim. New forms, checkbox AR/AP partial selection, expense CRUD, forecast/waterfall, two-leg funding, role-state controls and approved baseline actual/report outputs are operational, not recolored placeholders.30normal-login browser checks passed; screenshot fixtures are isolated Testing. See weekly delivery/manual for data completeness and finance controls; previous UI deliveries below remain historical.
<!-- /WC_WEEKLY_WORKSPACE_DELIVERED_20261123 -->

# UI terbaru  -  Report Center & Dynamic Roles, CR A-E

Pengguna menyetujui implementasi dengan "jalankan A-E". Sidebar Laporan/enam tab dan Administrasi/tujuh tab memakai shell mint/forest existing, scoped cards/filter/table/pagination/detail/provenance, metadata editor dan Approval Matrix. [Delivery](../reviews/report-center-rbac-delivery.md), [manual](../guides/user-manual-report-center-roles.md), [visual before/design/after](../../evidence/cr-reports-rbac/2026-11-17/comparison.html), [changed files](../reviews/report-center-rbac-changed-files.md).

Browser final shipped64PASS/0FAIL, no body overflow1672/1440/1024/390. Screenshots Testing sintetis, bukan SAP live. Header global-source picker berasal dari pekerjaan paralel yang dipertahankan; six accepted preview captures tidak byte-identical ke Phase10 dan tidak diklaim demikian. Financial templates/calculations tidak diganti demi mockup. Metadata textarea/fieldset dibenahi setelah screenshot review; body tables memakai font inherited. Full regression361tes/4103assertion PASS,0skip; fresh GlobalSource integration11/144PASS. Batas source drift dan live UAT di delivery.

CSS khusus report-center dibatasi data-report-center; tambahan metadata style hanya form metadata. Native export memakai status fetch nyata, disabled saat running, abort/error/success, tanpa progress palsu. Snapshot sebelum export dan unknown/bukti incomplete mengikuti backend. Form permission/metadata/policy mempunyai confirmation, revision dan server authorization. Accessible labels/focus dan scroll lokal dipertahankan; bukan sertifikasi WCAG penuh.

## Riwayat UI sebelumnya

# Latest UI — Phase10 Management Reports

Final browser45PASS/0FAIL,21screenshots; integrated306tests/3554assertions PASS. Six accepted preview PNG hashes unchanged. [Before/reference/after gallery](../../evidence/phase-10/2026-11-17/comparison.html).

Existing Dashboard /dashboard?mode=operational adds eight related report tabs; accepted local Dashboard/financial previews preserved. Canonical mint/forest styling, scoped filters/4KPI cards/white panels/private snapshot history, responsive table containers, pending/error/success/native validation. First visual review found inherited control-card/button class names were unstyled: define only inside management-reports, with rounded cards/primary actions and amber incomplete indicators. [Manual](../guides/user-manual-reports.md), [architecture](../reviews/phase-10-architecture.md), [delivery](../reviews/phase-10-delivery.md). Numbers and readiness follow scoped evidence, not mockup illustration. External live verification pending.

## Previous UI history

# Phase09 operational WC — 2026-11-17

Existing nine-tab WC preview remains accepted and unchanged. Operational mode adds actual budget/version/approval, source AR/AP plans, cutoff/actual/forecast/funding/private report on the same route. [Manual](../guides/user-manual-working-capital.md), [visual before/after](../../evidence/phase-09/2026-11-17/comparison.html), [delivery](../reviews/phase-09-delivery.md). Browser55/0,28screens; six accepted default-page PNG hashes identical. Mint/forest cards/tabs/palette retained; no mockup Connected/future actual/progress copied into evidence. First layout and form findings retained with corrections. Production/live UAT pending.

## Previous UI delivery history

# Current UI delivery — 2026-11-17

UI01–06 accepted; UI07 SAP/Sync delivered with Phase03 and UI08 Authorization/Audit with Phase02, under expanded written authorization. Manuals/comparisons: ui/UI_07_SAP.md, ui/UI_08_AUTHORIZATION.md. All six accepted preview PNG hashes remain identical after Phase08. Operational bank/AR/AP and intake use actual scoped local records and separate explicit modes; production does not receive dummy previews. Final evidence/continuation: reviews/PHASE_02_08_FINAL_DELIVERY.md. The earlier two-page redesign below is historical, not current feature/gate state.

## Historical first redesign

# FAROS Premium UI — Dashboard dan Rekonsiliasi Bank

Tanggal pekerjaan: 16 November 2026. Scope hanya dua halaman, berdasarkan instruksi pengguna setelah menyatakan Phase 1 selesai. UI siap direview; pekerjaan ini tidak melanjutkan Phase 2/6 atau membuka modul bisnis lain.

## Audit existing dan hasil sebelum/sesudah

Frontend existing adalah Laravel 13/Blade, CSS lokal dan JavaScript biasa. Tidak ada Tailwind atau framework SPA yang diganti. Autentikasi, auth+active middleware, role/permission yang tersedia, GET routes, model dan seluruh lima migration dipertahankan. Belum ada matching engine, granular RBAC, company policy atau approval service. Redesign tidak mengasumsikan komponen tersebut sudah ada.

| Area | Sebelum | Sesudah |
|---|---|---|
| Dashboard | Empat metrik kosong dan area kerja sederhana | Lima KPI, cash-flow chart, progress Bank/AR/AP, closing timeline, budget mingguan, alerts dan aktivitas ilustratif |
| Sidebar/top navigation | Kerangka foundation | Sidebar forest-green dengan active state, subnav Bank, topbar konteks sintetis, pencarian dan disclosure simulasi |
| Bank | Generic empty module view | Tabel mutasi, filter/search, pagination contoh, kandidat sesuai transaksi, detail bukti, dasar confidence, multi-invoice allocation dan remaining difference |
| Interaksi | Navigasi shell/placeholder | Dashboard↔Bank tanpa full reload, actual request pending/skeleton, failure+retry, feedback yang dapat ditutup, keyboard/focus handling |
| Data/approval | Belum tersedia | Data sintetis berlabel; bukan integrasi. Review/approval tetap disabled dan tidak ada financial POST |
| Halaman lain | Foundation existing | Tetap layout/CSS/JS existing, tidak direka ulang |

Acuan visual utama yang kini diotorisasi untuk dua halaman ini: `docs/ui-reference/dashboard-premium-green.png` dan `bank-reconciliation-premium-green.png`. Komposisi grid, sidebar, nav, KPI, cards/border/shadow, tabel dan panel detail diwujudkan dengan Blade/CSS/SVG; bukan menempelkan screenshot sebagai halaman. Token dari UI_DESIGN_TOKENS dipertahankan. Gambar 08/09 tetap referensi konteks budget; modul Working Capital sendiri tidak berubah.

Inspirasi UX pemilihan transaksi/counterpart dan alokasi mengikuti [Odoo bank reconciliation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/bank/reconciliation.html). Sumber resmi diperiksa melalui pencarian setelah direct fetch timeout. Fitur write-off/posting Odoo tidak disalin sebagai kemampuan FAROS/SAP.

## Menjalankan dan memakai

Jalankan aplikasi Laravel existing dari root:

```powershell
powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Buka http://127.0.0.1:8871 dan login memakai akun Anda yang sudah ada. Tidak ada auth baru atau password default. Jika belum memiliki akun, prosedur foundation `php artisan faros:user:create` tetap berlaku; lihat docs/guides/USER_MANUAL_FOUNDATION.md. MySQL 8.4 lokal pada 3307 diperlukan oleh auth existing, bukan untuk menyimpan data simulasi baru.

Di local/testing, Dashboard dan `/workspace/bank` memakai premium preview. **Environment selain local/testing menampilkan fallback foundation tanpa payload fixture**, sehingga dummy data tidak masuk production. Tidak perlu mengubah `.env`, menjalankan migration/seed atau menghubungkan SAP untuk melihat redesign lokal.

### Dashboard

- Lima KPI: Bank Difference, AR Outstanding, AP Outstanding, Projected Cash, Budget Mingguan. Angka adalah contoh; tidak ada badge SAP Connected.
- Cash Flow: pilih Realisasi & Forecast, Penerimaan AR atau Pembayaran AP. Hover/fokus titik grafik untuk angka dan keterangan minggu; tersedia tabel angka alternatif. W46 mempunyai actual sintetis; W47+ actual null tetap “Belum tersedia”, bukan nol.
- Pilihan minggu pada kartu Budget mengganti baseline/rencana, actual dan variance. AR variance = actual−budget; AP variance = budget−actual. AP favorable tetap diberi catatan kemungkinan pembayaran tertunda. Forecast tidak ditampilkan sebagai actual.
- Progress dihitung dari **status fixture**, bukan engine: Bank 3/8 matched, AR 1/5 settled, AP 1/5 settled. Delapan mutasi berisi 3 Matched, 3 Review, 1 Unmatched dan 1 Transfer. Tidak menyalin angka 138/147/87% dari gambar bila datanya tidak ada.
- Closing dan aktivitas terbaru diberi label ilustrasi; bukan status queue/SAP atau audit pengguna aktual. Alert bank membawa filter contoh ke halaman Bank. Link modul lain masih menuju shell existing.

### Rekonsiliasi Bank

1. Gunakan filter status/arah atau cari deskripsi, referensi dan ID dokumen. Search mempertahankan fokus. Pagination lokal 8/5 baris memproses hanya delapan contoh; bukan pagination backend untuk dataset produksi.
2. Pilih satu mutasi lewat radio atau nama transaksi. Panel kanan mengikuti transaksi terpilih; kandidat sebelumnya tidak dipakai untuk mutasi lain. Kasus tanpa kandidat menampilkan empty state dan menyembunyikan confidence.
3. Contoh penerimaan 75 juta memiliki tiga invoice AR; contoh pembayaran 120 juta memiliki tiga AP bills. Semua berasal dari contoh lokal, bukan dokumen SAP yang diambil lewat Service Layer.
4. Pada Alokasi ke Invoice, pilih beberapa invoice dan ubah nilai rupiah bulat. Negatif, kosong, pecahan, nilai tidak aman atau melebihi outstanding ditolak; total juga tidak boleh melebihi mutasi. Sisa valid dapat positif dan tetap merupakan draft skenario. Seimbang tidak membuat bank matched, AR/AP settled atau approved.
5. Dokumen SAP menampilkan **referensi contoh dan provenance**, bukan PDF/journal live. Dasar Kecocokan menjelaskan skor ilustratif 96%; tidak diklaim hasil matching engine. Tidak ada journal ID yang dikarang sebagai evidence eksternal.
6. Simpan Skenario Lokal menulis hanya ke `sessionStorage` tab browser dengan status `LOCAL_SCENARIO_ONLY`; tidak POST atau mengubah FAROS/SAP. Payload sama disimpan idempotent. Kegagalan storage menampilkan error, bukan success. Draft tidak dipulihkan sebagai approved state; reload menampilkan fixture lagi.
7. Riwayat Lokal hanya interaksi di memori sesi browser, bukan immutable financial audit. Notifikasi dapat ditutup dan tidak menetap menutupi konten setelah interaksi lain.
8. Tandai Review dan Setujui Pencocokan tetap disabled, karena workflow/permission/service belum ada. Data source status tidak diubah oleh checkbox atau total seimbang. Tab Transfer/Selisih/Bank-to-GL/Laporan mempertahankan empty state foundation; tidak mengimplementasikan fungsi fase berikutnya.

### Loading, error, success dan aksesibilitas

Muat Ulang dan navigasi premium memakai fetch GET nyata. Selama pending, shell ditandai aria-busy, skeleton/spinner tampil, refresh disabled dan single-flight mencegah request ganda. HTTP/network failure mempertahankan tampilan sebelumnya dengan error+retry; success hanya setelah respons berhasil. Tidak ada timer yang mengaku sinkronisasi/matching selesai.

Login/logout tetap form dan middleware lama, termasuk pencegahan double submit. Navigasi ke modul di luar scope tetap full page lewat link existing. Mobile menumpuk cards/panel dan membatasi scroll horizontal ke tabel/nav. Form mempunyai label, statuses mempunyai teks, detail tabs mendukung arrow/Home/End dan checkbox alokasi mempertahankan fokus. Ini pemeriksaan aksesibilitas terbatas, bukan sertifikasi WCAG menyeluruh.

## Data, kontrol dan relasi

Sumber angka: `demo/public/app.js` untuk KPI Bank/AR/AP, delapan mutasi dan AR/AP invoice; `demo/data/working_capital_weekly_budget.json` untuk minggu, cutoff, future null actual, forecast dan draft funding. `resources/data/premium-preview.json` merupakan **presentation fixture terisolasi**, dengan source_provenance. SIM IDs, kode referensi tambahan dan asosiasi kandidat adalah metadata presentasi sintetis. Tidak ada data dummy di tabel bisnis/production.

Projected Cash memakai W47 8,05 miliar dari fixture mingguan agar konsisten dengan cash roll-forward, bukan menyalin 7,05 miliar prototype lama. Budget W47 2,80 miliar adalah total penerimaan+pengeluaran yang direncanakan, bukan net cash. W46 tabel menunjukkan AR variance −200 juta dan AP variance +200 juta. Penggambaran grafik mengikuti data menurun yang tersedia; tidak mengarang tren naik atau actual masa depan untuk menyamai gambar.

```mermaid
flowchart LR
    F[Existing synthetic demo sources] --> P[Versioned presentation JSON]
    P --> G{Environment local or testing?}
    G -->|Yes| V[Premium Blade dashboard and bank]
    G -->|No| E[Original empty foundation views]
    V --> B[Browser filters and allocation scenario]
    B --> S[Session storage synthetic draft only]
    A[Existing auth and active-user middleware] --> V
```

**Migration impact: none.** Tidak ada tabel/kolom/FK/index atau ERD database yang berubah. Tidak ada engine/service reconciliation, auth, approval workflow, route mutation, SAP/HANA access, credential atau finance persistence baru. Company/source permission belum dibangun; fixture lokal bukan akses ke data company nyata. Audit pekerjaan ada pada plan, logs, hash inventory dan evidence; audit auth existing tetap bekerja, sedangkan interaksi preview tidak diklaim audit keuangan.

## File yang diubah

Existing files:

- `faros-app/app/Http/Controllers/WorkspaceController.php`: memilih premium presentation hanya untuk Dashboard/Bank dan hanya bila fixture lokal tersedia. Original dashboard/module views tetap fallback dan tidak ditulis ulang.
- `faros-app/tests/Feature/FoundationTest.php`: memperbarui assertion tampilan dashboard sesuai scope; negative permission/auth/source/database tests tetap dijalankan.
- `docs/CURRENT_PHASE.md`, `docs/DECISION_LOG.md`, `docs/HANDOVER_LOG.md`: otorisasi, status redesign, decisions, hasil dan batas.

New files:

- `faros-app/app/Support/PremiumPreview.php` dan `resources/data/premium-preview.json`: local environment gate dan adapter presentasi tanpa database.
- `resources/views/layouts/premium.blade.php`, `resources/views/components/premium-icon.blade.php`, `resources/views/workspace/premium/dashboard.blade.php`, `resources/views/workspace/premium/bank.blade.php`: dua halaman, shell dan icon SVG.
- `faros-app/public/css/premium.css`, `faros-app/public/js/premium.js`: styling/interaksi terisolasi.
- `faros-app/tests/Feature/PremiumUiTest.php`, `scripts/ui-redesign-browser-check.py`: feature dan browser checks.
- `docs/reviews/UI_REDESIGN_PLAN.md`, dokumen ini, serta `docs/evidence/ui-redesign/2026-11-16/`: scope sebelum coding, backups/manifest, results dan screenshot.

Semua path resources di atas berada di faros-app. `routes/web.php`, config business, auth controllers/middleware/models, migration files, shared original layout/CSS/JS, views modul lain, demo/source fixture dan PNG referensi dipertahankan. Git tidak tersedia di root/PATH; tidak ada commit claim. Inventori/hash sebelum/sesudah dipakai untuk audit scope, bukan pengganti riwayat git.

## Pengujian dan screenshot

Baseline browser sebelum perubahan: **48 PASS / 0 FAIL**, 12 screenshots dari UI foundation aktual, disimpan di `evidence/ui-redesign/2026-11-16/before/`. Script baseline memakai helper Phase 1 tanpa menimpa bukti Phase 1.

Final feature/regression suite: **42 tests, 299 assertions PASS**, termasuk environment production tanpa fixture, guest denial, auth existing, company/DB guard, no outbound requests, tidak ada finance POST, source null actual dan asset isolation untuk modul lain. Lihat [phpunit.txt](../../evidence/ui-redesign/2026-11-16/phpunit.txt) / [JUnit](../../evidence/ui-redesign/2026-11-16/phpunit.xml).

Final browser: **45 PASS / 0 FAIL**, 10 screenshots desktop/mobile serta empty/invalid/error/partial cases. Memeriksa allocation boundary, focus, candidate context, idempotent local save, storage error, pending/single-flight, error+retry, navigation/back, future null actual, mobile contained scroll dan unchanged Working Capital layout. Lihat [browser-results.json](../../evidence/ui-redesign/2026-11-16/after/browser-results.json).

Run PHPUnit awal mempunyai dua mismatch assertion presentasi (huruf besar empty state dan HTML ampersand literal), dikoreksi sesuai output aktual; body HTML pada initial failure evidence disingkirkan agar tidak menyimpan CSRF test temporer. Tidak menonaktifkan financial/auth negative checks. Run browser pertama 43/43 lulus; screenshot review menunjukkan teks perlu diperbesar dan toast perlu dismiss, lalu 45/45 final memverifikasi perbaikannya. Tidak ada klaim pixel-diff atau WCAG/load test yang belum dijalankan.

Perbandingan screenshot:

| Halaman | Sebelum | Sesudah |
|---|---|---|
| Dashboard | [Foundation](../../evidence/ui-redesign/2026-11-16/before/02-dashboard.png) | [Premium desktop](../../evidence/ui-redesign/2026-11-16/after/01-dashboard-desktop.png) · [Mobile](../../evidence/ui-redesign/2026-11-16/after/09-dashboard-mobile.png) |
| Bank | [Empty shell](../../evidence/ui-redesign/2026-11-16/before/04-bank.png) | [Premium desktop](../../evidence/ui-redesign/2026-11-16/after/03-bank-desktop.png) · [Mobile](../../evidence/ui-redesign/2026-11-16/after/10-bank-mobile.png) |

Tambahan: [future actual](../../evidence/ui-redesign/2026-11-16/after/02-dashboard-future-actual.png), [tanpa kandidat](../../evidence/ui-redesign/2026-11-16/after/04-bank-no-candidate.png), [filter kosong](../../evidence/ui-redesign/2026-11-16/after/05-bank-empty-filter.png), [invalid allocation](../../evidence/ui-redesign/2026-11-16/after/06-bank-invalid-allocation.png), [partial difference](../../evidence/ui-redesign/2026-11-16/after/07-bank-partial-allocation.png), [network error](../../evidence/ui-redesign/2026-11-16/after/08-bank-request-error.png).

## Kendala, rollback dan pekerjaan berikutnya

Gambar target memuat status Connected, jumlah dataset besar, tanggal/actual ilustratif dan aksi approval yang belum didukung existing app. Komposisi visual diwujudkan, tetapi isi tersebut diganti dengan disclosure, delapan record yang tersedia, null actual dan disabled actions agar tidak menipu pengguna. Background/ikon/grafik dibuat sebagai CSS/SVG, bukan salinan raster dari mockup. Tidak dilakukan pixel-perfect comparison otomatis.

Production preview sengaja tetap kosong. Backend company/source policy, real filtering/pagination, confidence engine, evidence verification, atomic allocation, cutoff/maker-checker/approval/snapshot dan immutable business audit tetap memerlukan fase serta persetujuan tersendiri. UI validation/sessionStorage tidak menggantikan financial negative tests. Tidak ada pengerjaan Rekening Koran, AR, AP, Working Capital atau Administrasi pada sesi ini.

Rollback: pulihkan hanya WorkspaceController, FoundationTest dan tiga dokumen existing dari backup scope yang dicatat di evidence/session.json; lepaskan file premium/test/docs baru yang dimiliki sesi setelah memeriksa absolute workspace path. Original dashboard/foundation view tetap ada. Jangan reset workspace, menghapus migration atau drop database. Tidak ada rollback SAP. QA memakai dan membersihkan hanya identitas sintetis sendiri pada test schema, menghentikan proses miliknya dan tidak menyentuh server/service pengguna.

Mohon review dua halaman dan screenshot. Tidak ada kelanjutan ke modul lain, Phase 2 atau integrasi produksi tanpa instruksi berikutnya.

## UI08 / Phase02 latest delivery

See `ui/UI_08_AUTHORIZATION.md` and `reviews/PHASE_02_DELIVERY.md`. Administration is now real company-scoped MySQL configuration/audit, not local synthetic finance. Six previously accepted UI views remain preserved. User preauthorized UI07–08 and sequential Phase02–08; earlier stop statements above are historical.

# Phase03 / UI07 delivery — completed locally 2026-11-17

Under preauthorized sequential gate: Phase02 completed before Phase03; Phase04 may now start. New SAP registry, encrypted hidden CLI credentials, strict host/IP/TLS/read-only adapter, exact Login/Logout auth exception, bounded period sync queue and immutable encrypted snapshots implemented. Four SAP tabs use actual FAROS config/history; no dummy Connected or sync data. User SAP Testing unavailable, local contract testing explicitly accepted. Production remains disabled. No SAP network/business writes performed.

Executed final suite **114 tests / 1770 assertions PASS**; browser **31 PASS / 0 FAIL**, 15 screenshots. Six accepted financial page PNG hashes equal before/final. Empty testing Phase03 migration down/up and local up executed, four additive tables/four immutability triggers; original migrations unchanged. Evidence: docs/evidence/phase-03/2026-11-16/. UI07 screenshot final ui07/after/07-sap-1672x941.png, responsive/mobile same directory. Browser before/first/review captures preserve initial findings. Full file delta inventory-diff.json.

Official SAP API showed InternalReconciliations keyed GET only; explicit IDs required, no invented collection endpoint. Local tests cover policy/nested-auth write negatives, host/pagination origin/window/duplicate protection, scope and revocation, source version change, retry/idempotence/history, encrypted secrets/payload and SQL immutability. Group UI expands to eight server-owned business objects. No live metadata, period historical completeness, high-volume or deployment proof claimed.

Browser found a foundation pageshow reload loop for permanently disabled forms. faros.js now marks genuine pending submissions and restores only persisted BFCache pending pages; no authentication replacement. First SAP visual used wrong header class/oversized art; fixed to shared header/icon/skyline. Sync text compacted into policy panels and five scope groups, matching reference composition with truthful empty data. Temporary navigation diagnostics contain no credentials. HTTP fake isolation corrected; initial regression evidence retained/sanitized.

Manual/comparison docs/ui/UI_07_SAP.md, guides/USER_MANUAL_SAP_SETUP.md; architecture ERD/SAP setup/flows and ADR047 updated. No Git available, no commit claimed. Phase03 source boundary backup was taken AFTER implementation, for later rollback; pre-Phase03 source rollback requires reversing explicit scope while retaining Phase02. Never drop populated immutable snapshots/audit; use forward migration. Runtime DDL remains denied.

Known setup: actual Testing endpoint/IP/CA, read-only SAP credentials, live metadata/date-field contract validation, queue worker/scheduler; Production intentionally disabled. Operational caps366 days/500 pages/10k rows per object. Failed/stale runs stay auditable, retry new key. No external identity assertion from configured CompanyDB alone. Phase09+ excluded.


# Phase04 delivery — 2026-11-17

Completed local implementation under sequential approval. Existing statements route now supports explicit operational mode (production default) with company/environment-scoped actual records, private upload/real byte progress/single-flight/checksum dedupe/immutable provenance and scanner queue. Gmail OAuth readonly adapter implements single-use state/session/user/version/PKCE/profile verification, encrypted offline refresh, sender/window checks, bounded attachments, manual fetch and disabled-by-default schedule. No outgoing email or SAP business write. Existing user1 remains configuration Admin only; catalog adds admin.email, no finance grants. No actual company/bank/mailbox seeded locally.

Executed final **138 PHPUnit tests / 1976 assertions PASS**. Browser **36 PASS / 0 FAIL**, 19 screenshots: real Testing upload, pending/single-flight, duplicate, injected network failure/retry, actual missing-scanner quarantine, all operational tabs/responsive. Six accepted financial page PNG hashes equal Phase03 baseline. New22 PHP files formatted via Pint; exact code delta inventory-diff.json. Schema migrations000005/6 add six tables/four provenance triggers, prior migrations unchanged. Initial000005 empty testing down/up passed; later guards applied local/testing; populated combined rollback was exercised and refused. Runtime CRUD only. Evidence docs/evidence/phase-04/2026-11-17, source-before.zip/session.json source backup excludes actual env/vendor/storage.

Initial findings retained: OAuthChallenge Eloquent default o_auth_challenges did not match explicit schema, corrected model table; production preview expectation changed to403 for unprivileged real intake, preserving no-fixture/guest/inactive negatives. Failure SQL/body evidence sanitized. No negative test disabled. Source identity/checksum/path/origins SQL rewriting/deletion rejected45000 while processing status updates remain allowed. SensitiveParameter metadata redacts credential/account arguments, raw provider errors not surfaced.

Guide docs/guides/USER_MANUAL_INTAKE_GMAIL.md; ERD/dictionary, security/matrix/flows and ADR048 updated. UI previews unchanged; profile exposes real intake without new module/framework. Real file namespace isolated by MySQL schema. Every duplicate arrival retained; QA actor/master retired with audit, original imports/files retained privately. User8871/MySQL untouched.

External setup still unavailable: Gmail OAuth client/actual owner consent, trusted malware scanner/signatures, and SAP Testing. API/scanner positive contracts run only in isolated automated tests, never called live or treated as external financial verification. Browser's real upload remains quarantined. No OCR/financial approval implemented in Phase04, Phase05 next. Known caps10MB,40MB expanded XLSX,100 entries selectors,100 messages/window,31day fetch window; no load/deployment certification claimed. Config Admin cannot upload/download all company docs automatically. Source rollback via scoped archive; populated evidence/audit must be retained, use forward migration.

Phase05 must add exact decimal parser, raw SAP decimal lexical preservation before finance, source identity/completeness/running balance validation, correction history and independent review/approval snapshot. Do not infer verified external evidence from an approval flag or unknown values as zero. Phase09+ not authorized.

