> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Mengubah role pengguna ? 12 Desember 2026

Buka **Otorisasi & Audit -> Pengguna** dengan akun yang memiliki hak mengelola pengguna. Cari akun yang dimaksud. Kolom **Role Terpasang** menampilkan setiap role dengan tombol **Cabut** tersendiri. Klik Cabut tepat di samping role yang salah; role lainnya tetap terpasang. Untuk menambah role, gunakan kolom **Tambah Role**, pilih role aktif yang belum dimiliki, lalu klik **Tambah**.

Perubahan dicatat pada audit dan berlaku pada pemeriksaan server berikutnya. Jika dua role memberikan izin yang sama, mencabut satu role masih menyisakan izin dari role lainnya. Company Access tetap dikelola terpisah. Administrator aktif terakhir dilindungi dengan tombol nonaktif dan pemeriksaan server. Tidak ada penghapusan akun atau histori approval. [Laporan perubahan dan bukti](../reviews/USER_ROLE_EDIT_20261212.md).

# Administrasi terbaru ? CR A?E

Tersedia tujuh tab: **Roles, Pengguna, Menu Permissions, Action Permissions, Company Access, Approval Matrix, Audit Trail**. Ikuti [panduan langkah lengkap](user-manual-report-center-roles.md) untuk metadata role, izin laporan, scope perusahaan, policy berjenjang, dan histori. Hak diri sendiri yang baru memerlukan Admin independen; Admin konfigurasi tidak otomatis finance. Catatan lima tab di bawah adalah sejarah UI08, bukan status sekarang.

## Riwayat UI08 / Phase02

# UI08 / Phase02 — Administrasi nyata FAROS

Pilih menu **Otorisasi & Audit / Administrasi** menggunakan akun Admin konfigurasi existing. Roles & Permissions shows real active users, roles, companies and audit totals; zero companies is truthful. Create a custom role, inspect permissions, create a user with 12–72-character mixed-case/numeric password, assign role, register real company and grant view independently. Financial approval requires a separate permission plus company approval scope and independent actor. Admin cannot give finance approval to itself. System roles locked. Disable users to revoke sessions; do not delete audit actors.

Audit Trail supports company/action prefix/date filters (WIB displayed, UTC stored), server pagination and sanitized event detail. “Verifikasi Rantai Audit” checks hashes/head at that moment; it is not bank/SAP evidence verification. CLI: `php artisan faros:audit:verify`. Catalog initialization/bootstrap only local/testing: `faros:security:install`, `faros:security:bootstrap --user-id=<existing-id>`. Already executed for local user1; do not bootstrap additional accounts as routine.

All POST actions server validated and audited atomically. Loading states disable submissions; errors retain honest status. Role+scope revocation takes effect on next server check. No SAP business writes, no automatic finance approval and no fixture-derived configuration.

Visual reference: `docs/ui-reference/08-authorization-premium.png`. Reused accepted sidebar/topbar/mint palette. Roles/matrix upper panels, approval/recent-audit lower panels, four KPI and five tabs implemented. Eight actual roles and real counts replace illustrative counts; workflow is policy description, not fabricated pending transactions. First capture revealed a literal Blade include in audit panel and clipped rows; newline/compact row spacing fixed and recaptured. Desktop/mobile and loader/error screenshots in evidence/phase-02/2026-11-16/ui08/after. Six accepted page captures compared separately.

Rollback: retain DB and immutable history. Restore owned frontend sources from scoped backup in session.json for visual rollback. Do not drop populated audit/security tables; export/retain dependencies and prepare forward migration if database rollback is ever needed. Dedicated migrator rollback only permits empty testing audit. Source-control unavailable; no commit claimed.


## Penetapan perusahaan holding - 12 Desember 2026

Buka **Administrasi / Company Access / Penetapan Perusahaan Holding** dengan permission `admin.companies`. Cari perusahaan nyata, pilih Holding atau Perusahaan operasional, lalu Simpan penetapan. Perubahan diaudit dan memiliki proteksi versi; tidak memberikan akses atau approval keuangan. Petunjuk lengkap: [Holding dan memori SAP](HOLDING_CONFIGURATION_AND_SAP_MEMORY.md).
