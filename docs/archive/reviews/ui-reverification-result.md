> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Verifikasi ulang Premium UI V3 - 18 November 2026

**Hasil akhir: PASS untuk seluruh source/environment yang tersedia.** Awalnya ditemukan jalur legacy dan state kosong yang tidak seragam; sudah diperbaiki dan diuji ulang.

## Matrix source nyata / sesi pengguna

Setiap sel mencakup seluruh tab modul tersebut. Link menuju screenshot tab pertama; semua tab tersedia pada galeri. Isi privat pada screenshot nyata disamarkan.

| Modul | Fixture Lokal | FAROS Testing | FAROS Production | SAP SMA Testing | SAP QA A/B Testing |
|---|---|---|---|---|---|
| Dashboard | [PASS (1 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-dashboard-0.png) | [PASS (1 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-dashboard-0.png) | [PASS (1 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-dashboard-0.png) | [PASS (1 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-dashboard-0.png) | PASS / PASS |
| Rekening Koran | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-statements-0.png) | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-statements-0.png) | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-statements-0.png) | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-statements-0.png) | PASS / PASS |
| Rekonsiliasi Bank | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-bank-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-bank-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-bank-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-bank-0.png) | PASS / PASS |
| Rekonsiliasi AR | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-ar-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-ar-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-ar-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-ar-0.png) | PASS / PASS |
| Rekonsiliasi AP | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-ap-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-ap-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-ap-0.png) | [PASS (5 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-ap-0.png) | PASS / PASS |
| Working Capital | [PASS (9 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-working-capital-0.png) | [PASS (9 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-working-capital-0.png) | [PASS (9 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-working-capital-0.png) | [PASS (9 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-working-capital-0.png) | PASS / PASS |
| Koneksi SAP | [PASS (4 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-sap-0.png) | [PASS (4 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-sap-0.png) | [PASS (4 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-sap-0.png) | [PASS (4 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-sap-0.png) | PASS / PASS |
| Otorisasi & Audit | [PASS (7 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-administration-0.png) | [PASS (7 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-administration-0.png) | [PASS (7 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-administration-0.png) | [PASS (7 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-administration-0.png) | PASS / PASS |
| Laporan | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-reports-0.png) | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-reports-0.png) | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-reports-0.png) | [PASS (6 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-reports-0.png) | PASS / PASS |
| Detail Management | [PASS (8 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-preview-management-report-0.png) | [PASS (8 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Testing-management-report-0.png) | [PASS (8 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-faros-Production-management-report-0.png) | [PASS (8 tab)](../../evidence/ui-reverification/2026-11-18/real-browser/source-sap-1-management-report-0.png) | PASS / PASS |
| Master akun bank (embedded) | PASS | PASS | PASS | PASS | PASS / PASS |

Master bank dibuktikan pada Upload Manual, termasuk kolom yang sama pada semua source; interaksi tersendiri mencatat34PASS. SAP QA A/B adalah sumber sintetis terisolasi, tidak disamarkan sebagai SAP SMA nyata. FAROS Production adalah environment data pada aplikasi lokal; tidak ada sumber SAP Production aktif atau deployment Production yang diubah.

## Canonical page dan bukti route

| Fungsi | Root yang sama untuk setiap provider |
|---|---|
| dashboard | `workspace.pages.dashboard` |
| statements | `workspace.pages.statements` |
| bank | `workspace.pages.bank` |
| ar | `workspace.pages.documents` |
| ap | `workspace.pages.documents` |
| working-capital | `workspace.pages.working-capital` |
| sap | `workspace.pages.sap` |
| administration | `workspace.pages.administration` |
| reports | `workspace.pages.report-center` |
| management-report | `workspace.pages.management-report` |
| bank-master | `workspace.pages.bank-master` |

Pemetaan controller/nomor baris, route runtime dan dependency view/component: [code-route-audit.json](../../evidence/ui-reverification/2026-11-18/code-route-audit.json), [routes.json](../../evidence/ui-reverification/2026-11-18/routes.json).40dependency UI diperiksa; tidak ada referensi runtime ke full legacy root. File lama tetap tersimpan sebagai rollback, bukan fallback. Template report-print adalah artefak cetak/export yang tidak menjadi alternatif halaman aplikasi.

## Temuan FAILED yang diperbaiki

| ID | Temuan awal | Perbaikan terkontrol | Akhir |
|---|---|---|---|
| UI-R01 | Detail Dashboard/Management masih memilih operations.reports; fixture mengabaikan details/tab | ManagementPage dan workspace.pages.management-report dipakai kedua provider dan snapshot lama; frame kosong tetap ada | PASS |
| UI-R02 | Panel/tabel Payment dan Credit Memo AR/AP hilang bila analysis kosong | Pemilihan panel berdasarkan tab, bukan keberadaan data | PASS |
| UI-R03 | Tabel hasil parsing hilang pada fixture/sumber kosong | Header/tabel tetap tampil, empty row eksplisit; koreksi tetap memerlukan statement/evidence/izin | PASS |
| UI-R04 | KPI laporan WC berubah label ketika payload belum ada | Pilihan empat KPI berdasarkan jenis laporan | PASS |
| UI-R05 | Panel Aging dan Control GL hilang saat belum ada analisis | Panel/bucket tetap tampil dengan nilai unknown, bukan nol | PASS |

Tidak ada perubahan service finansial, migration, route bisnis, model, permission, credential, approval atau posting SAP. Audit/source-session tetap melalui mekanisme existing.

## Bukti eksekusi akhir

- Satu run regresi akhir:46tes/1.759assertion PASS; canonical UI, source, Production runtime/CSRF, snapshot/export dan permission negatives.
- Sesi pengguna nyata:224kombinasi halaman/tab,1.458pemeriksaan PASS. KPI/tab/kolom tabel/judul panel/frame/contract dibandingkan dengan fixture per tab.
- Matrix sintetis akhir:1.865PASS/0FAIL, termasuk dua CompanyDB Testing, FAROS Production, loading/error/retry, restricted403 dan404;296PNG.
- Interaksi nyata:34PASS; grafik, tabel angka, tambah/reset baris alokasi, master bank;0POST finansial.
- Audit local/Testing valid;18migrasi masing-masing;0migrasi baru; web8871HTTP200. Browser audit pengguna logout/ditutup, profil sementara dihapus setelah target diverifikasi; browser utama tidak dipakai. QA sintetis retired dan prosesnya berhenti.

[Galeri per source/modul/tab](../../evidence/ui-reverification/2026-11-18/index.html) | [Ringkasan mesin](../../evidence/ui-reverification/2026-11-18/verification-summary.json) | [Panduan](../guides/ui-reverification-user-guide.md)

## Batas bukti

Tidak ada sumber SAP Production atau Staging yang tersedia; keduanya tidak dibuat/diaktifkan untuk screenshot. Production runtime diuji pada framework/database QA terisolasi, bukan klaim deployment. Kesamaan struktur tidak berarti nilai, jumlah baris, atau eligibility tindakan harus sama. Hak akses, evidence, cutoff, unknown, dan state approval tetap menentukan isi. Tidak ada klaim live SAP sync, pixel-perfect seluruh isi, atau business UAT; checklist UAT persisten tidak diubah.

## Iterasi dan rollback

Temuan awal dan failure logs tersimpan; satu assertion HTML entity dan satu ekspektasi CSRF Production pada test diperbaiki tanpa menonaktifkan proteksi. Invocation duplikat akibat working directory salah dihentikan; tidak dihitung sebagai pass. Final46run dan matrix browser di atas bersih. Token CSRF dari dump HTML fixture pada log gagal telah disamarkan. Restore hanya hunk milik task menggunakan legacy-fix-before.zip/empty-state-before.zip dan source.diff setelah memeriksa perubahan paralel. Pertahankan data finansial, audit, upload, source, roles, key dan18migrasi. Tidak ada fase baru dibuka.

Arsip perubahan: [changed-files.json](../../evidence/ui-reverification/2026-11-18/changed-files.json), [source.diff](../../evidence/ui-reverification/2026-11-18/source.diff), [hash screenshot](../../evidence/ui-reverification/2026-11-18/screenshot-sha256.json).
