> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Report Center & Dynamic Roles — hasil review desain

17 November 2026. **Audit dan rancangan selesai untuk review; implementasi belum dimulai.**

## Deliverables

Menu architecture, enam report catalog, stable permission registry/compatibility, delapan role template+custom bank-reader, SoD/self-escalation/last Admin controls, ERD/dictionary, additive migration proposal, minimal change sequence A–E, test matrix dan draft manual ada di [rancangan lengkap](report-center-rbac-design.md). Scope dan rollback tercatat sebelum penulisan artifact di [plan](report-center-rbac-plan.md). [Instruksi asli](report-center-rbac-request.md) dipertahankan agar agen lain tidak menginterpretasikan task ini sebagai izin implementasi.

## Hasil sebelum/sesudah rancangan

| Sebelum: aplikasi existing (tidak diubah) | Sesudah: proposal yang dapat direview |
|---|---|
| Laporan tersembunyi di mode Dashboard/profil; delapan tab teknis | Sidebar Laporan dengan enam tab request; exceptions/SLA/readiness menjadi Audit & Closing; Riwayat tombol |
| reports.view/export all-module; Bank-only belum cukup | Dua belas granular view/export codes + capture; dependency policy dan company scope eksplisit; adapter per jenis; legacy tetap all-module |
| Hanya CSV | Rencana XLSX/PDF asli/print, bukan rename CSV; snapshot/permission/revocation/expiry/private output |
| Role custom sudah dinamis, lima tab Admin | Tujuh tab, label/description editor, menu/actions satu registry, effective access guidance dan change diff |
| Self .approve dan role-own-edit guards existing | Penolakan semua net-new self rights pada seluruh jalur, termasuk company view/membership; independent authorized Admin |
| Approval Workflow diagram policy existing | Proposal konfigurasi versioned dengan current_version, restrictive typed bindings; tidak mengurangi tiga aktor/hard policies |

Semua sisi “sesudah” pada tabel adalah **rancangan**, bukan klaim fitur sudah tersedia.

## Referensi dan koreksi visual

Referensi utama: `docs/ui-reference/08-authorization-premium.png`; theme/WC juga diperiksa dari gambar assets/ui08/09, UI_DESIGN_TOKENS dan fixture budget. [Comparison HTML](../../ui/report-center-rbac/comparison.html) menampilkan referensi Admin dan screenshot desain berdampingan beserta alasan perbedaannya. Report Center belum memiliki gambar referensi dedicated; gunakan komposisi/table/detail mint yang sama, bukan mengklaim pixel match terhadap gambar yang tidak ada.

Dipertahankan dari Admin08: sidebar forest, brand lighthouse FAROS existing, top context, tab green, empat KPI putih, panel Roles/Matrix dua kolom, panel workflow/audit, border mint, rounded cards dan shadow lembut. Berbeda dengan sengaja: tujuh tab, matriks delapan action role terpilih, editor metadata, watermark SIMULASI dan keterangan keamanan. Halaman lebih panjang untuk filter dan penjelasan kontrol; tidak mengklaim identik pixel atau approval visual pengguna.

Koreksi setelah render pertama:

- Tombol Reset dalam mockup ternyata belum disabled (empat kegagalan pada empat viewport). Dinonaktifkan; seluruh tombol operasional di mockup kini disabled dan tidak ada form submission/backend success palsu.
- Matriks awal hanya menampilkan empat action. Dilengkapi menjadi view/create/update/delete/review/approve/export/manage; aksi yang tidak berlaku tetap “—”. Checkbox terpilih diberi tanda/check hijau berkontras, tidak hanya abu-abu disabled.
- KPI izin contoh awal tidak menghitung report-view+dua dependency dengan benar; label dikoreksi menjadi tiga izin.
- Ditambah periode akhir dan diperjelas bahwa jalur Phase10 mengharuskan akhir periode=cut-off; WC memakai aturan Minggu/as_of/horizon existing.
- Label selector bank dipendekkan untuk mobile. Tabel dan tab mendapat scroll lokal, halaman tidak mengalami overflow horizontal pada1672/1440/1024/390.

## Verifikasi yang dijalankan sekarang

1. `py scripts/report-center-design-audit.py before`:270 source files inventoried, Git executable/.git tidak ada; SELECT schema lokal/Testing masing-masing15 migration; RBAC/audit/capture tersedia, approval_workflows/steps belum tersedia. Tidak ada migration/seed/mutasi data atau identitas akun dibaca.
2. `py scripts/report-center-design-build.py`: empat HTML inti standalone. Comparison HTML terpisah adalah artifact kelima. Tidak memakai vendor atau runtime Laravel.
3. `py scripts/report-center-design-render.py`: **63 PASS,0 FAIL**,11 screenshot. Termasuk delapan captures Report/Role pada1672/1440/1024/390, hub, wireframe, comparison. Label control, simulation banner, image load, overflow, disabled actions, enam/tujuh tab, mock-state feedback, keyboard focus, mint token, tidak ada form/network data request/JS error diperiksa. Own Chrome dihentikan; server8871/MySQL dan Chrome pengguna tidak disentuh.
4. `py scripts/report-center-design-audit.py after`: final SHA270 file aplikasi dibanding baseline: **0 file aplikasi berubah, unchanged=true**, tercatat17 November2026 07:04:23UTC di app-source-preservation.json. Tidak mengubah migration/account/grant/data SAP.

Pemeriksaan pertama **58 PASS/4 FAIL** dipertahankan pada `design-browser-checks-first.json`, bukan dihapus atau dianggap pass. Setelah fix62/0 dan setelah menambah comparison63/0. Bukti final `design-browser-checks.json`. Full application suite tidak dijalankan ulang karena task tidak mengubah runtime; angka Phase10 306tes/3554assertions adalah hasil historis. Kontrol permission/approval baru, async backend dan XLSX/PDF **belum diuji sebagai implementasi**. Mock-state success hanyalah teks contoh berlabel desain.

Evidence root: `docs/evidence/report-center-rbac/2026-11-17/`.

## Screenshot

- [Laporan desktop](../../evidence/report-center-rbac/2026-11-17/reports-1672.png) dan [mobile](../../evidence/report-center-rbac/2026-11-17/reports-390.png).
- [Role Management desktop](../../evidence/report-center-rbac/2026-11-17/roles-1672.png) dan [mobile](../../evidence/report-center-rbac/2026-11-17/roles-390.png).
- [Wireframe](../../evidence/report-center-rbac/2026-11-17/wireframes.png) dan [perbandingan referensi](../../evidence/report-center-rbac/2026-11-17/comparison.png).

## File yang diubah/dibuat

Updated docs only: `docs/CURRENT_PHASE.md`, `docs/DECISION_LOG.md`, `docs/HANDOVER_LOG.md` (prepend latest CR; semua sejarah dipertahankan).

New documentation: `docs/UI_REDESIGN_PLAN.md`, `docs/reviews/REPORT_CENTER_RBAC_PLAN.md`, `REPORT_CENTER_RBAC_REQUEST.md`, `REPORT_CENTER_RBAC_DESIGN.md`, `REPORT_CENTER_RBAC_REVIEW.md`.

New mockup files: `docs/ui/report-center-rbac/index.html`, `reports.html`, `roles.html`, `wireframes.html`, `comparison.html`, `design.css`, `design.js`.

New reproducible design helpers: `scripts/report-center-design-audit.py`, `report-center-design-build.py`, `report-center-design-render.py`. New evidence: before/after app SHA, document backup ZIP, schema-readonly.json, first/final browser JSON,11PNG screenshots. Tidak ada app/migration/Composer/financial engine file milik task yang berubah.

## Kendala dan pekerjaan berikutnya

Implementasi tertahan pada gate yang **diminta pengguna**, bukan kendala teknis. Setelah approval: recheck live source/schema sebelum A–E; gunakan blueprint ini tanpa mengulang Phase1/acceptedUI. Reuse AccessControl, SecurityAdministration, AuditTrailService, ManagementReports, CashEvidence/CashReportService, existing shell/partial nav. Jangan mencabut old grants/capture access saat menambah registry. Tambah metadata report kind/version yang authenticated sebelum menerapkan hak sempit; jangan sekadar mengganti RIGHTS.

Belum dikerjakan: kode menu/adapters/granular grants, metadata migration, customrole editor, policy version binding/threshold activation, XLSX/PDF/print, backend negatives dan full regression suite untuk perubahan tersebut. Tipe FK UUID existing telah diperiksa di migration dan harus dicek lagi di schema live sebelum DDL. Published approval versions tetap immutable; pergantian kebijakan lewat current pointer untuk kasus baru. Persetujuan CR bukan izin Production/Phase11/12, bukan bukti SAP live dan bukan izin posting SAP.

Manual draft ada pada bagian10 dokumen desain; manual existing tetap berlaku sampai implementasi tersedia. Semua petunjuk laporan menggunakan menu/tab/tombol, tidak meminta user mengetik endpoint.
