> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase 01 — Laravel/MySQL foundation delivery

Tanggal: 16 November 2026, Asia/Jakarta. **Implementasi Phase 1 siap direview; Phase 2 belum diotorisasi.** Dasar otorisasi tertulis pengguna: “lanjutkan ke phase 1”. Temuan review Phase 0 tetap tercatat, bukan dinyatakan lulus atau selesai secara otomatis.

## Hasil yang benar-benar tersedia

Aplikasi Laravel riil di `faros-app/`, terpisah dari prototype `demo/`. Laravel 13.42.0 dan 108 paket Composer terkunci, PHP 8.5.10, MySQL 8.4.3 lokal. UI Blade/CSS/JS memakai token mint; tidak membutuhkan Node/npm atau layanan luar. Pemilihan Laravel 13 mengikuti [release/support policy resmi](https://laravel.com/framework/docs/13.x/releases), serta pola [session authentication](https://laravel.com/framework/docs/13.x/authentication) dan [testing environment](https://laravel.com/framework/docs/13.x/testing) resmi; versi tepat diverifikasi dari dependency lock.

Login/logout session, pemeriksaan akun aktif pada setiap workspace request, lima kegagalan login/60 detik, provisioning akun CLI dengan prompt password tersembunyi, dan audit autentikasi teredaksi berjalan pada MySQL. Tidak ada public registration, password default, seed user dummy, company seed atau permission approval finansial.

Dashboard dan tujuh shell modul dapat dibuka setelah login. Seluruh nilai keuangan belum tersedia, bukan nol. Working Capital mempunyai sembilan tab yang terpisah; actual, budget, rencana, cutoff dan funding belum diimplementasikan sebagai engine/data. Tab beralih melalui HTTP tanpa full reload saat JavaScript aktif, dengan fallback link biasa. Tidak ada tombol success simulasi, transaksi bisnis, approve, reconcile, SAP sync, email fetch atau OCR.

## Acceptance dan bukti

Semua file bukti berada di [evidence Phase 1](../../evidence/phase-01/2026-11-16). Bukti tidak memuat `.env`, password, APP_KEY, request body, CSRF token atau cookie values.

| Kriteria | Hasil aktual | Bukti |
|---|---|---|
| Dependency Laravel nyata dan lock | PASS: Laravel 13.42.0, Composer validate strict, audit advisories/abandoned kosong | composer.lock, composer-validate.txt, composer-audit.json |
| MySQL 8 lokal dan test isolation | PASS: schema/account terpisah; testing account ditolak membaca development | phpunit.xml dan database-summary.json |
| Auth normal/invalid/inactive/lockout/logout | PASS | phpunit.txt, phpunit.xml |
| Session fixation protection, auth-audit failure fail-closed | PASS: session ID berubah setelah login, marker preserved; audit exception meninggalkan guest | AuthenticationTest, phpunit.xml |
| Validation, weak/duplicate provisioning, empty seeder | PASS | ProvisionAccountTest, phpunit.xml |
| Company uniqueness, auth FK, scope guards | PASS | FoundationTest, TestDatabaseGuardTest |
| HTTP CSRF, cookie flags, encryption | PASS: no-token POST 419; HttpOnly/SameSite=Lax; session row encrypted and decrypts to authenticated session without exposing content | browser-results.json |
| Browser UI/tab/mobile | PASS: 48 checks, 12 screenshot, no captured runtime JS exception or outbound app request | browser-results.json, PNGs |
| No future-phase mutation routes | PASS route surface: POST reconcile/approve/sync absent; module pages GET only | routes.json, FoundationTest |
| Test migration down/up | PASS: five files down → only migration repository; up → eleven tables | migration-rollback.json |
| Actual root launcher | PASS: /login, CSS, JS, /up HTTP 200 on 8871; owned process tree stopped | launcher-results.json, launcher.log |
| Financial engine/RBAC/SAP integration/UAT | NOT IMPLEMENTED, sesuai batas Phase 1 | Tidak diberi klaim pass dari UI atau katalog 150 skenario |
| Gate Phase 1 → 2 | PENDING USER REVIEW | Tidak ada otorisasi Phase 2 dalam sesi ini |

Suite final: **35 tests, 189 assertions, tanpa failure/error**, disimpan dalam [phpunit.txt](../../evidence/phase-01/2026-11-16/phpunit.txt) dan JUnit [phpunit.xml](../../evidence/phase-01/2026-11-16/phpunit.xml). Feature tests memakai transaksi pada testing schema, bukan migrate:fresh. Guard diuji menolak database development/production, user root, host/port lain, SQLite, URL override dan config cached. Guard juga dipanggil tanpa syarat dari TestCase sebelum trait transaksi, sehingga config cache lokal tidak dapat melewati pemeriksaan hanya dengan menutupi APP_ENV=testing.

Run awal tidak seluruhnya lulus: `phpunit-initial.xml` memuat tiga failure akibat nilai default `is_active` yang belum ada pada instance model baru sebelum refresh DB. Default model disamakan dengan default schema; suite final lulus. Browser attempt 01 gagal karena working directory router QA salah; attempt 02 menemukan pemeriksaan nama atribut HttpOnly yang case-sensitive dan ekspresi selector helper yang salah kutip. Helper diperbaiki, lalu run final 48/48 lulus; hasil awal tetap disimpan pada browser-attempt-01/02.json dan log attempt 01. Tidak mengubah aplikasi untuk menonaktifkan CSRF atau melemahkan assertion agar lulus.

Timing di browser-results.json hanyalah sampel navigasi lokal dengan polling DevTools, bukan P95/load-test finansial atau benchmark 100k baris. Empat request launcher membuktikan server/asset/liveness, bukan readiness SAP atau production.

## Migration impact dan relasi

Dua schema baru pada MySQL 8.4 loopback 3307: `faros_phase01_local` dan `faros_phase01_testing`. Dua akun DB acak dengan grant hanya ke schema masing-masing dibuat oleh helper lokal; credential disimpan di `.env`/`.env.testing` yang diabaikan git dan tidak dicetak. Tidak ada schema existing/production/SAP/MySQL 5.5 yang dimigrasikan.

Migrasi baru di `faros-app/database/migrations/`:

1. `0001_01_01_000000_create_users_table.php`: users, password_reset_tokens, sessions; FK sessions.user_id SET NULL, active flag.
2. `0001_01_01_000001_create_cache_table.php`: cache dan cache_locks.
3. `0001_01_01_000002_create_jobs_table.php`: jobs, job_batches, failed_jobs; belum ada business jobs.
4. `2026_11_16_000001_create_companies_table.php`: company master kosong, unique company_code.
5. `2026_11_16_000002_create_auth_events_table.php`: sanitized auth trail, user FK, request/action/time indexes.

Total sebelas tabel termasuk repository `migrations`. Lima migrasi applied pada development dan testing; rollback/up diuji **hanya pada testing** setelah memeriksa users/companies/auth_events kosong. Database development tidak di-reset/rollback. Migration reference `laravel-starter/` tidak dipakai, dan sap_data_sources/financial/weekly budget tables belum dibuat.

```mermaid
erDiagram
 users |o--o{ sessions : authenticates
 users |o--o{ auth_events : actor
 companies {
  bigint id PK
  varchar company_code UK
  varchar company_name
  boolean is_active
 }
```

Dictionary implemented dengan tipe/null/default/index/FK/up/down ditambahkan pada [ERD_AND_DATA_DICTIONARY](../architecture/erd-and-data-dictionary.md). Company belum mempunyai user grants atau route data; relasi user-company/SAP source adalah pekerjaan Phase 2/3. Auth user FK SET NULL dan instance-only append protection belum setara audit immutable; lihat batas di bawah.

## User/system flow dan akses

GET `/` → login atau dashboard; GET `/login` → form CSRF; POST `/login` → validation/limit/active user → audit → session regeneration → intended workspace. Invalid login dicatat tanpa email/password mentah. POST `/logout` → audit → invalidate session/rotate token → login. Akun dinonaktifkan kehilangan akses workspace saat request berikutnya. CLI `faros:user:create` → hidden password + input validation → user dan audit insert dalam satu transaksi.

Controller utama: AuthenticatedSessionController dan WorkspaceController. LoginRequest mengatur validation/limit; EnsureActiveUser menolak akun nonaktif. RequestIdentifier membuat UUID serta headers pada respons web yang selesai. AuthEventRecorder hanya menyimpan actor, keyed identity hash, action, UTC dan request ID. Semua workspace harus melewati auth+active middleware; module/tab server allowlist menolak input tak dikenal/array.

Seluruh akun aktif pada Phase 1 hanya bisa melihat kerangka kosong. Tidak ada company/source/business record yang dibuka, query bisnis, export, SAP connection, atau perubahan finansial. Hak akses menu granular, company policies, role editor dan approval engine belum ada; halaman Administrasi menyatakan batas ini.

## Audit coverage

| Action | Implementasi | Negative/rollback evidence |
|---|---|---|
| user.provisioned | User + event atomik, password hash, hidden prompt | Weak/duplicate account rejected; no dummy seed |
| login.succeeded | Actor/request/UTC; session regenerated | Audit write exception logs user out; session fixation test |
| login.failed | HMAC normalized identity, no raw input | Wrong password/inactive, identity/secret absent from event JSON |
| login.throttled | Same redacted identity after five failures | Sixth attempt remains guest even with correct password |
| logout | Actor/request/UTC before session invalidation | Guest after logout; dashboard denied over real HTTP |
| session.revoked | Inactive actor request | Existing session to inactive user redirected to login |
| audit edit/delete | Eloquent instance throws | Update/delete model tests fail closed |

Ini subset auth, bukan audit engine Phase 2. Direct SQL, migration account, FK nulling dan privileged DB access belum ditahan oleh hash-chain/DB append-only privileges; backup, retention, key rotation dan event coverage bisnis belum ada. Raw request/IP/user-agent tidak disimpan dalam auth_events; IP/user-agent tetap ada di infrastruktur sessions Laravel. QA menghapus hanya synthetic test identity/events pada schema testing; bukan pola penghapusan audit untuk aplikasi operasional.

## Screenshot

Desktop: [Login](../../evidence/phase-01/2026-11-16/01-login.png), [Dashboard](../../evidence/phase-01/2026-11-16/02-dashboard.png), [Rekening Koran](../../evidence/phase-01/2026-11-16/03-statements.png), [Bank](../../evidence/phase-01/2026-11-16/04-bank.png), [AR](../../evidence/phase-01/2026-11-16/05-ar.png), [AP](../../evidence/phase-01/2026-11-16/06-ap.png), [Working Capital](../../evidence/phase-01/2026-11-16/07-working-capital.png), [SAP](../../evidence/phase-01/2026-11-16/08-sap.png), [Administrasi](../../evidence/phase-01/2026-11-16/09-administration.png).

Mobile: [Working Capital](../../evidence/phase-01/2026-11-16/10-working-capital-mobile.png), [Dashboard](../../evidence/phase-01/2026-11-16/11-dashboard-mobile.png), [Login](../../evidence/phase-01/2026-11-16/12-login-mobile.png). Nama Reviewer Phase 1 adalah identitas QA sintetis hanya pada testing schema, sudah dibersihkan. Gambar 08/09 existing tetap referensi visual; nilainya tidak dipakai sebagai data Laravel.

## Changed files dan peluncuran

Ownership ditulis sebelum coding pada [implementation plan](phase-01-implementation-plan.md). Baru: seluruh `faros-app/` beserta dependency lock dan tests; START_FAROS_APP.ps1; setup/check/browser helper di scripts; manual foundation; plan/delivery dan evidence Phase 1. Update terbatas: root .gitignore, README awal, CODEX_READ_FIRST, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG dan empat dokumen architecture. Scaffolding Vite/welcome/example tests yang tidak dipakai dihapus hanya dari aplikasi baru.

`demo/`, fixture, assets/ui, laravel-starter, serta evidence Phase 0 tidak diubah. Tidak ada git metadata di root/git di PATH; tidak mengklaim commit. Inventori sebelum/sesudah dan manifest perubahan ada di evidence; secrets/vendor/framework runtime dikecualikan dari manifest deliverable.

Inventori akhir juga menemukan dua penambahan di luar ownership sesi: `docs/ui-reference/bank-reconciliation-premium-green.png` dan `docs/ui-reference/dashboard-premium-green.png`. Keduanya tidak ditulis, diubah atau dihapus oleh pekerjaan Phase 1 ini; dicatat sebagai external additions dan dibiarkan utuh. Acuan visual yang diotorisasi sesi tetap gambar 08/09 dan UI_DESIGN_TOKENS.

Panduan: [USER_MANUAL_FOUNDATION](../guides/user-manual-foundation.md). Untuk akun pertama, jalankan `php artisan faros:user:create` di faros-app. Dari root jalankan `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1`, buka http://127.0.0.1:8871. Server QA dan launcher smoke milik sesi sudah dihentikan. Service MySQL dan server pengguna lainnya dibiarkan berjalan.

## Batas, rollback dan gate

Belum production-ready: HTTPS/secure cookies, runtime/migration DB privilege separation, production secret store, RBAC/company/source scope, full immutable audit, password reset/MFA, performance/load/backup/retention/deployment/UAT masih perlu fase terkait. Default Secure=false hanya untuk loopback HTTP. Jangan membuka developer server ke jaringan publik.

Financial negative tests (double counting, cross-period cutoff, maker-checker, revision locks, provisional inclusion, funding consolidation) **belum executable**, karena engine/tabel belum dibuat. Endpoint yang tidak ada tidak menggantikan financial service tests. Katalog 150 descriptor bukan hasil eksekusi engine. Temuan Phase 0 tentang status prototype/invalid master/fokus/input, fixture duplikat, normalisasi versi/FK, coverage 13 company dan auth-suffix reference tetap terbuka untuk fase masing-masing; policy SAP referensi yang gagal tidak dipasang pada Laravel baru.

Rollback kode hanya milik sesi di workspace yang sudah diverifikasi; dokumen existing punya salinan temporary pada path di session.json. Jangan menghapus/reset file pengguna. DDL rollback terbukti pada test schema, tidak memberi izin drop development schema/account setelah berisi pekerjaan. APP_KEY dan credential lokal harus dipertahankan aman bila data/sesi ingin disimpan. Tidak ada SAP rollback.

**Permintaan approval:** review implementasi Phase 1, panduan, screenshot, tests dan batas di atas. Phase 2 (RBAC/company scope/audit lengkap) hanya boleh dimulai setelah persetujuan tertulis pengguna. Otorisasi Phase 1 tidak mencakup produksi atau SAP live.
