> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# MASTER PROMPT CODEX
# FAROS PREMIUM UI V3 — IMPLEMENTASI PRESISI BERDASARKAN 8 GAMBAR

## A. KONTEKS PROYEK

Saya sedang mengembangkan aplikasi FAROS — Finance Reconciliation & Working Capital Suite.

Teknologi:
- Laravel/PHP.
- MySQL 8.
- SAP Business One HANA sebagai core ERP.
- SAP Business One Service Layer sebagai integrasi read-only.
- Multi-company.
- UI/UX terinspirasi Odoo Accounting.

STATUS:
Phase 1 Laravel, MySQL, dan fondasi proyek sudah selesai.

TUGAS:
Lakukan peningkatan antarmuka aplikasi FAROS menggunakan 8 gambar premium terbaru sebagai target desain.

**JANGAN MEMBUAT PROYEK BARU.**

Gunakan proyek Laravel yang sekarang.

Jangan mengulang Phase 0 atau Phase 1.

Jangan mengganti framework atau struktur sistem tanpa persetujuan.

---

## B. DOKUMENTASI WAJIB DIBACA

Sebelum mengerjakan apa pun:

1. Baca AGENTS.md.
2. Baca 00_START_HERE/README.md jika tersedia.
3. Baca docs/CODEX_READ_FIRST.md.
4. Baca docs/CURRENT_PHASE.md.
5. Baca docs/DECISION_LOG.md.
6. Baca docs/HANDOVER_LOG.md.
7. Baca dokumentasi frontend existing.
8. Periksa route, controller, view, component, CSS, dan aset existing.

Jika file tidak ditemukan, laporkan dan lanjutkan dengan dokumentasi yang tersedia.

Jangan mengarang isi dokumentasi.

Identifikasi apakah frontend menggunakan Blade, Livewire, Inertia, Vue, React, Tailwind, atau teknologi lainnya.

Pertahankan stack existing.

---

## C. REFERENSI GAMBAR WAJIB

Pelajari file berikut secara visual:

1. docs/ui-reference/01-dashboard-premium.png
2. docs/ui-reference/02-bank-reconciliation-premium.png
3. docs/ui-reference/03-bank-statement-ocr-premium.png
4. docs/ui-reference/04-ar-reconciliation-premium.png
5. docs/ui-reference/05-ap-reconciliation-premium.png
6. docs/ui-reference/06-working-capital-premium.png
7. docs/ui-reference/07-sap-sync-premium.png
8. docs/ui-reference/08-authorization-premium.png

Pastikan kedelapan file benar-benar ada dan dapat dibuka.

Jika gambar belum tersedia, berhenti pada pekerjaan yang membutuhkan gambar. Jangan mengganti referensi visual dengan tebakan.

Gambar merupakan target desain utama.

Pelajari:
- Layout.
- Sidebar.
- Header.
- Komposisi.
- Warna.
- Tipografi.
- Ukuran kartu.
- Padding dan spacing.
- Border radius.
- Shadows.
- Status badges.
- Charts.
- Filters.
- Tables.
- Detail panels.
- Buttons.
- Tabs.
- Responsive behavior.

**JANGAN HANYA MEMBUAT UI YANG MIRIP SECARA UMUM.**

Targetnya adalah implementasi yang mendekati komposisi visual gambar secara presisi, tetapi tetap responsif, aksesibel, dan fungsional.

---

## D. DESIGN SYSTEM GLOBAL

Gunakan tema FAROS Premium Green.

Contoh design tokens:

Primary Green: #078647
Primary Hover: #056B39
Dark Green Sidebar: #064B37
Mint Background: #EEF9F2
Soft Green: #DDF5E7
Surface: #FFFFFF
Primary Text: #153A2A
Secondary Text: #638276
Border: #CDE8D8
Success: #16834B
Warning: #D99118
Danger: #D84B51

Angka warna di atas adalah baseline. Cocokkan kembali dengan gambar referensi secara visual.

Gunakan CSS variables atau theme tokens agar seluruh halaman konsisten.

Gunakan tipografi modern dengan hierarki yang jelas.

Tidak diperbolehkan membuat setiap halaman mempunyai desain berbeda.

---

## E. GLOBAL LAYOUT

Semua halaman menggunakan:

### Sidebar

- Logo FAROS.
- Dashboard.
- Rekening Koran.
- Rekonsiliasi Bank.
- Rekonsiliasi AR.
- Rekonsiliasi AP.
- Working Capital & Budget Mingguan.
- Koneksi SAP & Sync.
- Otorisasi & Audit.
- Gambar Referensi jika dibutuhkan pada environment demo.

Gunakan active state yang jelas.

Sidebar dapat collapse dan expand.

### Top Navigation

- Company selector.
- SAP source/CompanyDB selector.
- Period selector.
- SAP connection status.
- Notification.
- User profile.

Company, source, dan periode harus berasal dari state aplikasi yang benar.

Jangan hardcode PMO/Z_PMI2 sebagai satu-satunya sumber.

### Global Components

Buat reusable components:

- AppLayout.
- Sidebar.
- Topbar.
- PageHeader.
- KPI Card.
- StatusBadge.
- FilterBar.
- DataTable.
- Pagination.
- SearchInput.
- DetailPanel.
- AllocationTable.
- ProgressIndicator.
- AuditTimeline.
- LoadingOverlay.
- EmptyState.
- ErrorState.
- ConfirmationDialog.

Gunakan nama mengikuti konvensi framework frontend existing.

---

# F. HALAMAN 1 — DASHBOARD KEUANGAN

REFERENSI:
01-dashboard-premium.png

Bangun dashboard berdasarkan komposisi gambar.

### Header

Dashboard Keuangan FAROS.

### KPI

- Bank Difference.
- Piutang Outstanding.
- Utang Outstanding.
- Projected Cash.

### Visualisasi

- Tren Arus Kas.
- Saldo Kas Actual vs Forecast.
- Progress Rekonsiliasi Bank.
- Progress Rekonsiliasi AR.
- Progress Rekonsiliasi AP.
- Closing Readiness.

### Panel bawah

- Weekly Budget.
- Alert & Tindak Lanjut.
- Recent Activity.

Setiap KPI dan grafik harus siap menerima data backend pada fase yang sesuai.

Untuk sekarang, boleh menggunakan fixture demo lokal yang diberi label SIMULASI.

Jangan mengklaim data berasal dari SAP live.

---

# G. HALAMAN 2 — REKONSILIASI BANK

REFERENSI:
02-bank-reconciliation-premium.png

Gunakan konsep Odoo Bank Matching.

### KPI

- Matched.
- Perlu Review.
- Unmatched.
- Bank-to-GL Difference.

### Tabs

- Matching.
- Transfer Antarbank.
- Transfer Antarperusahaan.
- Selisih & Issue.
- Bank-to-GL.

### Workspace

Kiri:
- Daftar transaksi bank.
- Search.
- Filter.
- Status.
- Date range.
- Debit/Credit.
- Pagination.

Tengah:
- Detail mutasi.
- Kandidat SAP.
- Multiple Allocation.
- Remaining Difference.
- Bukti dan referensi.
- SAP Journal/Payment relationship.

Kanan:
- Matching quality.
- Potential duplicate.
- Reconciliation insight.
- Suggested resolution.

### Actions

- Simpan Draft.
- Ajukan Review.
- Lihat Bukti SAP.
- Tandai Issue.
- Tambah Alokasi.
- Hapus Alokasi.

Approval harus mengikuti permission dan workflow resmi aplikasi.

Jangan menggunakan tombol approval langsung yang melewati separation of duties.

Jangan mengubah SAP B1.

---

# H. HALAMAN 3 — REKENING KORAN

REFERENSI:
03-bank-statement-ocr-premium.png

Bangun satu menu dengan tabs:

- Email Inbox.
- Upload Manual.
- PDF OCR Review.
- CSV/Excel Mapping.
- Validasi & Approval.
- Riwayat Import.

### Email Inbox

Tampilkan:
- Sender.
- Subject.
- Attachment.
- Received Date.
- Status.
- Search.
- Filter.
- Preview.
- Fetch Progress.

### PDF OCR Review

Tampilkan:
- Original PDF viewer.
- OCR extracted fields.
- Transaction table.
- Confidence.
- Low-confidence warning.
- Opening/Closing Balance.
- Running Balance Check.
- Correction controls.

Gunakan preview PDF berdampingan dengan data hasil pembacaan.

### CSV/Excel Mapping

Tampilkan:
- Preview rows.
- Sheet selection.
- Header detection.
- Date mapping.
- Reference mapping.
- Description mapping.
- Debit mapping.
- Credit mapping.
- Balance mapping.
- Validation.

### Approval

Alur:

Received → Parsed → Validated → Reviewed → Approved for Reconciliation.

Email dapat diambil secara otomatis, tetapi approval tidak boleh otomatis tanpa kebijakan resmi.

Jangan menggunakan OCR untuk membaca file Excel/CSV yang sudah terstruktur.

---

# I. HALAMAN 4 — REKONSILIASI AR

REFERENSI:
04-ar-reconciliation-premium.png

### KPI

- Total Piutang.
- Current.
- Overdue.
- Unapplied Payment.

### Tabs

- Invoice.
- Incoming Payment.
- Credit Memo.
- Alokasi.
- Aging & AR-to-GL.

### Workspace

Kiri:
- Customer invoices.
- Customer filter.
- Aging.
- Outstanding.
- Status.

Tengah:
- Incoming Payment.
- Payment details.
- Multiple invoice allocation.
- Partial payment.
- Remaining amount.
- SAP evidence.

Kanan:
- Aging chart.
- Top overdue customer.
- Allocation quality.
- Reconciliation insight.

Jangan menyamakan pembayaran masuk ke bank dengan pelunasan invoice SAP.

Jangan membuat transaksi SAP.

---

# J. HALAMAN 5 — REKONSILIASI AP

REFERENSI:
05-ap-reconciliation-premium.png

### KPI

- Total Utang.
- Current.
- Overdue.
- Unapplied Payment.

### Tabs

- Tagihan.
- Outgoing Payment.
- Credit Memo.
- Alokasi.
- Aging & AP-to-GL.

### Workspace

Kiri:
- Supplier bills.
- Due date.
- Outstanding.
- Aging.
- Status.

Tengah:
- Outgoing Payment details.
- Multiple AP allocation.
- Partial AP.
- Supporting documents.
- Remaining payment difference.

Kanan:
- Payment completeness.
- Vendors due soon.
- Duplicate payment risk.
- Early-payment discount opportunities.
- Reconciliation insight.

Jangan menganggap Bank Matched otomatis berarti AP sudah selesai.

---

# K. HALAMAN 6 — WORKING CAPITAL

REFERENSI:
06-working-capital-premium.png

### Tabs

- Ringkasan.
- Saldo Cut-off.
- Budget Mingguan.
- Rencana AR.
- Rencana AP.
- Forecast.
- Funding Holding.
- Budget vs Actual.
- Laporan.

### KPI

- Saldo Cut-off.
- Budget AR.
- Budget AP.
- Proyeksi Saldo Akhir.

### Budget Mingguan

Tampilkan:
- Week.
- Period.
- Company.
- Bank.
- Opening Balance.
- Budget AR.
- Actual AR.
- Variance AR.
- Budget AP.
- Actual AP.
- Variance AP.
- Forecast Closing.
- Approval Status.

### Tambahan

- Weekly cash flow chart.
- Budget vs Actual chart.
- Cut-off validation.
- Funding Holding.
- Recommendations.

Tampilkan data mingguan per perusahaan serta konsolidasi.

Perusahaan dapat mempunyai beberapa rekening bank.

Saldo cut-off harus mempunyai status:
- VERIFIED.
- PROVISIONAL.
- MISSING.

Jangan menganggap saldo yang tidak tersedia sebagai nol.

Actual untuk periode yang belum terjadi harus ditampilkan sebagai Belum Tersedia.

---

# L. HALAMAN 7 — SAP B1 INTEGRATION

REFERENSI:
07-sap-sync-premium.png

### Tabs

- Data Source.
- Test Koneksi.
- Sync Periode.
- Riwayat.

### Data Source

- Company.
- Environment.
- CompanyDB.
- Service Layer URL.
- Credential Secret Reference.
- Connection Status.

### Period Sync

- Object selection.
- Start date.
- End date.
- Manual Period Sync.
- Incremental Sync.
- Destination MySQL.
- Progress.
- Sync History.

SAP B1 merupakan read-only source.

Autentikasi Service Layer sesuai kebutuhan SAP diperbolehkan.

Dilarang melakukan business document write dari FAROS.

CompanyDB dipilih untuk menentukan sumber SAP yang ingin dibaca.

Jangan menganggap pemilihan CompanyDB sebagai migrasi database FAROS.

---

# M. HALAMAN 8 — OTORISASI & AUDIT

REFERENSI:
08-authorization-premium.png

### Tabs

- Roles.
- Menu Permissions.
- Company Access.
- Approval Workflow.
- Audit Trail.

### Workspace

- Role management.
- User management.
- Menu permissions.
- Action permissions.
- Company access scope.
- Approval matrix.
- Audit event history.

### Authorization

Permission harus diterapkan pada backend.

Menyembunyikan menu saja tidak cukup.

Terapkan:
- Least privilege.
- Company isolation.
- Separation of Duties.
- Approval workflow.
- Audit trail.

Setiap perubahan permission harus tercatat dan dapat ditelusuri.

---

# N. PERFORMANCE & LOADING

Setiap halaman wajib mempertimbangkan:

- Reusable frontend components.
- Pagination.
- Server-side filtering untuk data besar.
- Lazy loading.
- Debounced search.
- Request cancellation jika didukung.
- Query optimization.
- Database indexes yang sesuai.
- Loading state.
- Skeleton loader.
- Progress indicator.
- Error state.
- Retry yang aman.
- Pencegahan double submission.

Jangan membuat semua data dari 13 perusahaan dimuat sekaligus pada setiap halaman.

Jangan membuat full-page reload yang tidak diperlukan jika stack existing mendukung navigasi parsial.

---

# O. PRESISI IMPLEMENTASI

Gunakan gambar sebagai visual acceptance baseline.

Jalankan siklus:

1. Buka gambar referensi.
2. Audit implementasi halaman saat ini.
3. Identifikasi komponen yang dapat dipakai ulang.
4. Implementasikan perubahan.
5. Jalankan aplikasi.
6. Ambil screenshot pada viewport yang sama dengan gambar.
7. Bandingkan screenshot dengan referensi.
8. Perbaiki perbedaan layout, typography, spacing, warna, dan komposisi.
9. Uji responsif.
10. Dokumentasikan hasil.

Jangan mengklaim visual 100% identik jika belum diverifikasi.

Untuk ukuran desktop gunakan viewport konsisten, misalnya 1600 × 900, lalu validasi juga pada 1440 × 900 dan ukuran tablet.

Mockup gambar adalah referensi estetika dan penempatan komponen, bukan spesifikasi logika bisnis.

Jika angka, status, atau contoh akuntansi pada mockup bertentangan dengan perhitungan finansial yang benar, gunakan logika bisnis yang benar dan dokumentasikan penyesuaiannya.

---

# P. BATASAN PENGEMBANGAN

JANGAN:

- Membuat proyek Laravel baru.
- Mengulang Phase 1.
- Menghapus migration.
- Mengubah database production.
- Mengubah transaksi SAP.
- Mengubah matching algorithm tanpa scope.
- Mengubah approval rules tanpa scope.
- Menghapus audit history.
- Mengganti frontend framework.
- Mengubah modul lain secara diam-diam.
- Menggunakan dummy data sebagai data SAP Production.

Jika suatu halaman belum memiliki backend yang diperlukan, gunakan fixture demo yang terisolasi dan dokumentasikan keterbatasannya.

---

# Q. DOKUMENTASI SETIAP MODUL

Untuk setiap halaman yang dikerjakan, buat:

1. UI Reference.
2. UI Component Mapping.
3. Route & View Mapping.
4. User Flow.
5. User Manual.
6. Permission Requirements.
7. Data Requirements.
8. Loading & Error States.
9. Screenshot Before/After.
10. Test Results.
11. Change Log.
12. Handover Notes.

Simpan dalam docs/ui/ dan perbarui:

- docs/CURRENT_PHASE.md.
- docs/DECISION_LOG.md.
- docs/HANDOVER_LOG.md.

Jangan mengubah status phase resmi tanpa persetujuan.

---

# R. URUTAN EKSEKUSI

Gunakan urutan:

UI-01 Dashboard.
UI-02 Rekening Koran.
UI-03 Rekonsiliasi Bank.
UI-04 Rekonsiliasi AR.
UI-05 Rekonsiliasi AP.
UI-06 Working Capital.
UI-07 SAP Integration.
UI-08 Otorisasi & Audit.

Urutan tersebut adalah urutan desain UI.

Implementasi tetap tunduk pada phase aktif dan dependensi backend.

Jika Phase 2 sedang aktif, jangan mengambil alih pekerjaan backend Phase 2 tanpa persetujuan.

Boleh mengimplementasikan komponen visual dengan fixture terisolasi apabila tidak mengganggu phase aktif.

---

# S. TUGAS CODEX SEKARANG

Laksanakan:

1. Baca seluruh dokumentasi proyek.
2. Buka delapan gambar referensi.
3. Audit seluruh layout UI existing.
4. Tentukan shared design system.
5. Buat UI implementation matrix per halaman.
6. Buat file impact analysis.
7. Buat urutan implementasi yang aman terhadap Phase 2.
8. Implementasikan hanya UI-01 Dashboard jika phase dan approval yang berlaku mengizinkan.
9. Jalankan test dan screenshot comparison.
10. Dokumentasikan hasil.
11. Berhenti setelah UI-01 selesai.

Jika UI-01 tidak dapat diimplementasikan karena phase gate, buat rencana dan berhenti untuk approval.

Jangan langsung mengimplementasikan seluruh delapan halaman.

TARGET:

FAROS mempunyai antarmuka premium yang konsisten dengan delapan gambar, navigasi efisien, workflow terinspirasi Odoo, serta tetap menjaga Laravel/MySQL existing, kontrol keuangan, dan SAP B1 read-only.
