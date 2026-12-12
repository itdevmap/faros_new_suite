> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# CODEX — FAROS PREMIUM UI V3
## CHANGE REQUEST: REPORT CENTER & DYNAMIC ROLE PERMISSIONS

### KONDISI PROYEK

Aplikasi FAROS sudah menyelesaikan Phase 1 menggunakan Laravel dan MySQL.

Saat ini saya ingin menyempurnakan rancangan navigasi serta Phase 2 Otorisasi.

Jangan membuat proyek baru atau mengulang Phase 1.

SAP Business One tetap menjadi core ERP dan diakses melalui Service Layer secara read-only.

### 1. BACA DOKUMENTASI EXISTING

Sebelum perubahan:

- AGENTS.md
- docs/CODEX_READ_FIRST.md
- docs/CURRENT_PHASE.md
- docs/DECISION_LOG.md
- docs/HANDOVER_LOG.md
- Master Prompt FAROS Premium UI V3
- Dokumentasi tabel dan relasi database

Audit route, middleware, model user, role, permission, menu existing, layout, dan migrations.

Jangan menduplikasi fitur yang sudah ada.

### 2. BUAT MENU UTAMA LAPORAN

Tambahkan satu menu utama:

**Laporan**

Submenu/tab:

1. Laporan Bank
2. Laporan AR
3. Laporan AP
4. Laporan Working Capital
5. Laporan Konsolidasi
6. Audit & Closing

Gunakan pola Odoo-inspired Report Center.

Sediakan filter:

- Perusahaan
- Sumber SAP
- Periode
- Cut-off
- Bank Account / Customer / Supplier jika relevan
- Status rekonsiliasi
- Currency

Sediakan:

- Preview laporan
- Ringkasan KPI
- Detail dan drill-down
- Export Excel/PDF sesuai permission
- Print jika relevan
- Loading indicator
- Empty/error state
- Pagination untuk data besar

Jangan membuat laporan keuangan dengan angka hardcoded pada environment operasional.

Jika backend laporan belum tersedia pada phase aktif, buat UI menggunakan data fixture terisolasi dan tandai sebagai SIMULASI.

### 3. NAVIGASI TANPA MENAMPILKAN URL KEPADA USER

Seluruh laporan harus dibuka melalui menu, tab, tombol, atau drill-down pada aplikasi.

Jangan meminta user mengetik URL.

Jangan menampilkan raw endpoint atau URL teknis sebagai petunjuk penggunaan laporan.

Gunakan Laravel named routes dan route helpers pada internal implementation.

URL routing internal tetap diperbolehkan dan diperlukan secara teknis, tetapi tidak boleh dijadikan metode navigasi manual bagi user.

Terapkan route authorization dan company scope pada backend.

Jangan bergantung pada penyembunyian menu untuk keamanan.

### 4. DYNAMIC ROLES & PERMISSIONS

Buat antarmuka Administrasi:

- Users
- Roles
- Menu Permissions
- Action Permissions
- Company Access
- Approval Matrix
- Audit Trail

Administrator berwenang dapat:

- Membuat role.
- Mengubah nama/deskripsi role.
- Mengaktifkan/menonaktifkan role.
- Mengatur permission menu.
- Mengatur permission tindakan.
- Mengatur company scope.
- Menetapkan role kepada user.
- Melihat histori perubahan permission.

Permission minimum:

view
create
update
delete
review
approve
export
manage

Permission harus granular per modul dan per laporan jika diperlukan.

Gunakan permission key yang stabil, misalnya:

reports.bank.view
reports.bank.export
reports.ar.view
reports.ap.view
reports.working_capital.view
reports.consolidated.view
users.manage
roles.manage
permissions.manage

Jangan menggunakan teks label menu sebagai satu-satunya identifier permission.

### 5. SECURITY CONTROL

Wajib:

- Backend authorization via Policy/Gate/Middleware.
- Least privilege.
- Company-level data isolation.
- Separation of Duties.
- Approval matrix berdasarkan jenis transaksi dan kewenangan.
- Cegah user mengubah permission dirinya untuk mendapatkan hak lebih tinggi tanpa otorisasi.
- Cegah perubahan yang menyebabkan tidak ada administrator aktif.
- Cache invalidation saat permission berubah.
- Penolakan akses harus dicatat pada audit trail.

Konfigurasi role yang dapat diubah tidak boleh membypass kebijakan keamanan sistem.

### 6. DATABASE & RELATIONSHIP

Audit struktur database existing.

Jika belum tersedia, rancang tabel dengan nama yang mudah dipahami, misalnya:

roles
permissions
role_permissions
user_roles
user_company_access
approval_workflows
approval_steps
audit_events

Nama ini hanya contoh, sesuaikan dengan struktur yang sudah ada.

Buat ERD dan data dictionary.

Setiap relationship harus mempunyai foreign key serta indeks yang sesuai.

Jangan menjalankan migration destruktif.

### 7. UI REFERENCE

Ikuti FAROS Premium UI V3:

- Background hijau muda.
- Sidebar hijau tua.
- Card putih, shadow lembut.
- Status badge jelas.
- Search, filter, tabs, dan pagination.
- Reusable components.
- Loading state dan confirmation dialog.

Gunakan `08-authorization-premium.png` sebagai referensi utama Admin UI.

Untuk menu Laporan, buat wireframe dan mockup high-fidelity baru dengan design system yang sama sebelum implementasi.

Jangan mengganti desain delapan modul existing tanpa scope.

### 8. USER MANUAL & AUDIT TRAIL

Dokumentasikan:

- Cara Administrator membuat role.
- Cara mengubah permission.
- Cara menetapkan akses perusahaan.
- Cara menetapkan approval workflow.
- Cara user membuka laporan dari menu.
- Cara melakukan export laporan.
- Cara memeriksa siapa yang mengubah permission.

Audit trail mencatat:

- Actor/user
- Timestamp
- Company scope
- Role/permission yang berubah
- Previous value
- New value
- Request ID
- Hasil perubahan

Jangan mencatat password, token, atau secret.

### 9. TESTING

Uji:

1. User tanpa permission tidak melihat menu.
2. User tanpa permission ditolak ketika memanggil route langsung.
3. Role yang diubah berlaku untuk user terkait.
4. Permission export terpisah dari view.
5. Akses perusahaan lain ditolak.
6. User tidak dapat menaikkan permission sendiri secara tidak sah.
7. Preparer tidak dapat approve transaksi sendiri.
8. Perubahan role terekam di audit trail.
9. Permission cache diperbarui.
10. Tidak ada regresi pada modul existing.
11. Tidak ada data SAP yang berubah.

### 10. EXECUTION ORDER

Tahap pertama:

1. Audit implementasi existing.
2. Buat menu architecture.
3. Buat report catalog.
4. Buat role permission matrix.
5. Buat ERD impact analysis.
6. Buat mockup Laporan dan Role Management.
7. Buat minimal change plan.
8. Presentasikan untuk persetujuan.

Setelah disetujui, implementasikan secara bertahap dalam Phase 2 atau task yang sesuai dengan roadmap resmi.

Update:

docs/CURRENT_PHASE.md
docs/DECISION_LOG.md
docs/HANDOVER_LOG.md
docs/UI_REDESIGN_PLAN.md

Jangan memulai Phase 3 SAP Sync hanya karena menu Laporan membutuhkan data SAP.

BERHENTI setelah audit dan rancangan jika belum ada approval implementasi.
