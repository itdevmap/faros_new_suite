> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase 01 — Scope, ownership, acceptance dan rollback

## Otorisasi dan batas

Pada 16 November 2026 pengguna menulis **“lanjutkan ke phase 1”**. Ini dicatat sebagai persetujuan perpindahan dari review Phase 0 untuk mengimplementasikan Phase 1. Temuan Phase 0 tetap terbuka; tidak dinyatakan lulus atau otomatis sudah diperbaiki. Phase 2 dan seterusnya belum diotorisasi.

Owner sesi: Codex `/root`, tanpa delegasi. Scope: Laravel riil, MySQL 8 lokal, migrasi fondasi, session authentication, isolated tests, UI mint dan halaman shell kosong yang jujur untuk modul masa depan, dokumentasi/audit autentikasi dan provisioning. Tidak membuat engine keuangan, weekly budget tables, RBAC lengkap, SAP source/client/sync, email atau OCR.

## Inventori sebelum coding

- Root belum mempunyai Laravel terpasang, composer.json atau artisan. `laravel-starter/` hanya referensi dengan satu migrasi companies/sap_data_sources. Jangan menyalinnya seolah integrasi selesai.
- `.git` tidak ada di root dan git tidak tersedia di PATH. Gunakan SHA-256 inventori untuk scope sesi; tidak mengklaim commit.
- PHP 8.5.10 dengan pdo_mysql, mbstring, curl, openssl, DOM/XML/ZIP tersedia; Composer 2.10.3 tersedia. Node tidak diperlukan untuk Blade + CSS/JS lokal.
- MySQL 8.4.3 terverifikasi pada loopback port 3307; schema `faros_phase01_local` dan `faros_phase01_testing` belum ada. MySQL 5.5 port 3306 serta server lain pada 8000/8765 bukan target perubahan.
- Laravel 13 dipilih sebagai release stabil yang masih didukung; verifikasi metadata Packagist dan dokumentasi resmi dilakukan sebelum bootstrap. Versi exact akan dikunci composer.lock.
- Standar visual: UI_DESIGN_TOKENS dan gambar 08/09; fixture Working Capital tetap sintetis dan tidak disalin menjadi seed aplikasi.

## File ownership

- Baru seluruh `faros-app/`: skeleton Composer resmi, composer.lock, app/Http/Controllers/Auth/AuthenticatedSessionController.php, app/Http/Controllers/WorkspaceController.php, app/Http/Requests/Auth/LoginRequest.php, app/Http/Middleware/RequestIdentifier.php, app/Models/{User,Company,AuthEvent}.php, app/Services/AuthEventRecorder.php, app/Providers/AppServiceProvider.php, bootstrap/app.php, routes/web.php dan routes/console.php.
- Baru/ubah di aplikasi: config/{app,auth,database,session,faros}.php, migrations fondasi users/sessions/cache/jobs/companies/auth_events, database/factories dan seeders (tanpa dummy default), tests/Feature + Unit, tests/TestCase.php, phpunit.xml, .env.example + .env.testing.example, resources/views/{layouts,auth,workspace}, public/{css,js}, README.
- Baru helper root: START_FAROS_APP.ps1, scripts/setup-faros-local.php (setup eksplisit lokal, tidak auto-seed), scripts/check-phase01.ps1 dan browser QA bila perlu.
- Update terbatas: root .gitignore; 00_START_HERE/README.md; docs/CODEX_READ_FIRST.md; docs/CURRENT_PHASE.md; DECISION_LOG; HANDOVER_LOG; architecture/{ERD_AND_DATA_DICTIONARY,SYSTEM_ARCHITECTURE,MODULE_SYSTEM_FLOWS,SECURITY_AUTH_AUDIT}.md.
- Baru docs/guides/USER_MANUAL_FOUNDATION.md; docs/reviews/PHASE_01_DELIVERY.md; docs/evidence/phase-01/2026-11-16/ termasuk screenshot, inventori, hasil tests/migration/dependency checks.
- `.env`, `.env.testing`, framework storage/logs/vendor/cache dan backup lokal diabaikan git. Tidak menampilkan credentials, APP_KEY, cookies, raw auth request atau password di bukti.
- Tidak mengubah demo, fixture, sembilan PNG kanonik, laravel-starter atau evidence Phase 0. Temuan referensi SAP ditunda sampai Phase 3; policy yang gagal tidak dipakai aplikasi baru.

## Kontrak sebelum implementasi

Route: GET / → login/dashboard; GET /login dan POST /login (guest, CSRF, rate limit); POST /logout (auth, CSRF); GET /dashboard dan GET /workspace/{module} (auth, allowlist module). Tidak ada financial mutation, public registration, SAP endpoint atau action approval. Per-module tab adalah navigasi shell dan menampilkan belum diimplementasikan.

Controller: AuthenticatedSessionController untuk login/logout; WorkspaceController untuk shell. LoginRequest memvalidasi field tanpa mem-flash password dan membatasi percobaan. AuthEventRecorder merekam login berhasil/gagal/lockout/logout/user provision tanpa rahasia. CLI `faros:user:create` membuat akun riil dengan password prompt tersembunyi dan audit dalam transaksi. Tidak memberi default password atau approval finansial.

Schema: users (id, name, email unique, password hash, is_active, remember_token, timestamps); sessions (id string PK, nullable user_id FK→users set-null, IP/user_agent/payload/last_activity sesuai Laravel); password_reset_tokens bawaan bila dipertahankan didokumentasikan sebagai infrastruktur tanpa reset UI. companies (id, company_code varchar32 unique, company_name varchar160, is_active, timestamps). auth_events (id, nullable user_id FK→users set-null, request_id UUID/index, action/index, identity_hash nullable, occurred_at UTC/index). Cache/locks dan jobs/job_batches/failed_jobs bawaan untuk fondasi framework, tanpa worker bisnis. Tidak ada financial amount table pada fase ini.

Tidak ada akses data company di shell, sehingga tidak membuka data lintas company sebelum company-scoped RBAC Phase 2. Tidak ada source SAP yang dibuat. Audit auth adalah subset fondasi; hash chain, retention, authorization dan audit keuangan lengkap tetap Phase 2+.

Local setup membuat schema development/testing baru dan dua akun DB berbeda dengan password acak, masing-masing dibatasi schema sendiri. Konfigurasi aktual disimpan lokal, tanpa output secret. Setup menolak schema/account yang sudah ada agar tidak menimpa pekerjaan lain. Uji refresh/rollback hanya pada DB testing exact dan environment testing, tidak pada local/prod.

## Acceptance dan pengujian

1. Composer dependency lock, Laravel nyata bisa boot tanpa Node; tidak ada auto SQLite fallback atau migrasi saat create-project.
2. Migrasi hanya FAROS lokal MySQL 8; MySQL testing terpisah dengan user DB terpisah. Uji duplicate company/email, FK, sessions dan rollback/up pada test schema.
3. Login/logout, hashing, inactive user, invalid credentials, throttling, guest route denial, session invalidation, CSRF dan audit redaction diuji nyata. Test harness memeriksa target database sebelum transaksi/refresh.
4. Seluruh modul shell hijau muda, aksesibel, responsive, sembilan tab WC ada dan tidak menampilkan data dummy atau actual kosong sebagai nol. Tidak mengklaim engine budget, approval, saldo atau SAP sudah bekerja.
5. Bukti migration status, tests, dependency audit, screenshot nyata login/dashboard/module shells, manual, ERD/dictionary implemented vs proposed, known limitations dan handover.
6. Cek hash sumber existing tidak berubah di luar ownership. Hentikan proses QA milik sesi; jangan menghentikan service MySQL/server pengguna. Akhiri Phase 1 dengan permintaan review, tidak lanjut Phase 2.

## Rollback

Backup dokumen existing sebelum edit. Rollback kode hanya `faros-app/` dan helper/dokumen baru yang dimiliki sesi; verifikasi absolute path tetap di workspace sebelum penghapusan. Jangan gunakan git reset/clean. Migrasi down dalam urutan child→parent; verifikasi reversible hanya pada DB test baru. DB development berisi akun nyata tidak boleh di-drop/refresh otomatis. Penghapusan schema/account FAROS khusus membutuhkan verifikasi target dan instruksi eksplisit pengguna bila sudah berisi pekerjaan. Tidak ada rollback SAP karena tidak ada akses SAP.
