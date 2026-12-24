# Master Cicilan & Leasing - laporan implementasi

Status: **selesai secara teknis**, setelah keputusan pengguna 17 Desember 2026: **Total sisa jadwal kontrak**. Laporan ini melengkapi status BLOCKED pada laporan15/kontrak16. Tidak membuka fase bisnis baru, melakukan deployment production, mengubah hak akses atau menyetujui dokumen finansial nyata.

## Audit, arsitektur dan sumber

[Scope sebelum coding](17-installment-implementation-scope.md), [panduan / ERD / kamus data](18-installment-master-guide.md). Master memakai cash_workflows jenis loan_schedule, revisi immutable dan cash_snapshots existing. Tiga tabel usulan awal tidak dibuat karena akan menggandakan model existing. Migrasi: **0**; baseline38 Ran. Tidak ada drop/rename/delete data/history.

Dasar otorisasi = jumlah seluruh pokok + bunga + biaya pada seluruh sisa jadwal kontrak, termasuk tanggal di minggu mendatang; bukan nominal satu minggu. Nominal dihitung server dengan Decimal(20,4), bukan nilai total/basis dari client. Mapping memakai authority budget existing per company/environment/currency. Published bands tetap diberlakukan; tidak ada ambang nominal baru yang ditebak. Bila belum ada published band, perilaku RBAC existing tetap berlaku. Approval hanya untuk data jadwal, bukan kontrak pinjaman atau pencairan.

Master berada dalam editor kanan Budget Mingguan, bersama pengeluaran, tanpa tab utama baru. Input/revisi/draft, baris komponen dan tanggal eksplisit, pencarian AP lokal, submit/review/return/approve/withdraw, riwayat komentar dan sumber approved tersedia. Tanggal/komponen baru kosong sampai diisi, bukan nilai nol yang diasumsikan. Versi sumber approved tetap digunakan walau revisi draft mengubah kreditur/jenis.

Cicilan non-AP dipilih ke budget dengan nominal parsial/tanggal. Source snapshot dan identitas cicilan bertahan saat edit. Reservasi lintas rekening/minggu dan versi approved diperiksa di transaksi dengan lock company; revisi draft lebih kecil tidak melepaskan komitmen approved. Proyeksi harian, funding, actual dan laporan tetap memakai expense canonical existing. Master tidak otomatis memilih seluruh utang sebagai pengeluaran minggu ini.

Cicilan terkait AP hanya melalui picker/pembayaran AP; tidak menjadi expense kedua. Metadata AP/settlement dari client dibuang dan diturunkan dari sumber. Referensi AP terbuka tidak bisa dihapus/relabel melalui revisi/ID baru. Penghapusan memerlukan dokumen AP closed/zero terautentikasi pada sumber terkini dengan as-of sesuai; tidak ditemukannya dokumen di daftar open bukan bukti lunas. Tanggal AP mengikuti ekstraksi SAP existing, bukan otomatis tanggal akhir periode snapshot, dan ditampilkan saat memilih AP.

Realisasi tetap terpisah. Hanya native actual yang approved serta bank outgoing fully matched dapat mendukung roll-forward sisa jadwal non-AP. Actual overrun turut mencadangkan kapasitas; pembayaran yang sudah terjadi tidak dibuka ulang menjadi kapasitas baru. Loan source0/closed tidak langsung menyatakan bank payment actual atau contractual discharge. Source/weekly approval/actual tidak dicampur.

## File yang diubah

- EXTEND `faros-app/app/Services/WorkingCapital/WeeklyPlanning.php`.
- EXTEND `faros-app/app/Services/ApprovalPolicy.php`.
- EXTEND `faros-app/routes/web.php`.
- EXTEND `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php`.
- EXTEND `faros-app/app/Services/WorkingCapital/WeeklyBudgetDisplay.php`.
- EXTEND `faros-app/resources/views/workspace/pages/weekly/editor.blade.php`.
- EXTEND `faros-app/public/js/weekly-workspace.js`.
- EXTEND `faros-app/public/js/weekly-budget-detail.js`.
- ADD `faros-app/app/Services/WorkingCapital/LoanSchedules.php`.
- ADD `faros-app/app/Http/Controllers/LoanScheduleController.php`.
- ADD `faros-app/resources/views/workspace/pages/weekly/loan-schedules.blade.php`.
- ADD `faros-app/public/js/weekly-loan-schedules.js`.
- ADD `faros-app/tests/Feature/LoanScheduleTest.php`.
- ADD `faros-app/tests/Feature/LoanScheduleActualTest.php`.
- ADD `scripts/weekly-installment-browser.py`.
- ADD `scripts/weekly-installment-runtime.php`.
- ADD `scripts/weekly-installment-evidence.py`.
- ADD `scripts/weekly-installment-audit.php`.

Alasan: WeeklyPlanning mengintegrasikan source/kapasitas dan state machine; ApprovalPolicy menambahkan satu alias jenis dokumen ke budget; WeeklyBudgetDisplay mempersiapkan register/AP lewat worker existing; controller/routes menerapkan kontrak endpoint/RBAC; Blade/JS memberi operasi di editor kanan dan provenance; tests/helpers merekam bukti. Tidak ada perubahan engine Bank/AR/AP, SAP sync, model/table atau tema/global shell. Perubahan Closing concurrent dipertahankan dan tidak diklaim sebagai ownership.

Dokumentasi:16-19 dan catatan bertanda pada startup/current phase/decision/handover/weekly architecture. Bukti, preimage, patch dan manifest: docs/evidence/weekly-installment-master/2026-12-17.

## Hasil verifikasi

**38 kasus unik terbaru PASS, 355 assertions; 27 pemeriksaan Chrome PASS.** Hasil berasal dari latest-per-class/method, bukan penjumlahan run berulang. [Ringkasan mesin](../../evidence/weekly-installment-master/2026-12-17/test-summary.json).

16 kasus baru mencakup total kontrak/threshold, jumlah palsu dari client, retry, alokasi parsial lintas rekening/minggu, source frozen, independent approval, revisi stale, approved reservation, missing/unapproved source, non-AP/AP dedup, metadata AP palsu/penghapusan mapping, currency, reader/AP permission, current closed AP, actual overrun/roll-forward, prepared actor/source invalidation, dan query-cache identity.22 kasus existing terkait mencakup approval policy, enam tab/bookmark/source guards, original biaya/AR/AP/revisi/approval/cut-off/CSV-print dan dua leg funding.

Kasus positif actual/AP memakai source/analysis/reconciliation/snapshot native pada database Testing terjaga, bukan bypass bukti. Run awal gagal karena fixture melakukan matching ulang bank yang sudah dipakai, membandingkan count global dengan count terscope, mengharapkan202 alih-alih redirect saat source berubah, dan belum menyiapkan AP open/current extraction dengan benar. Fixture dipertegas; guard tidak dilemahkan. Semua XML percobaan tetap disimpan. Browser harness awal hanya memeriksa DOM tersembunyi; capture dikoreksi agar benar-benar membuka drawer/editor dan disimpan terpisah. Tidak ada UAT bisnis/certification SAP live yang diklaim; checklist UAT canonical tidak diubah.

[Perbandingan visual](../../evidence/weekly-installment-master/2026-12-17/visual-comparison.html): desktop1672x941, tablet768 dan ponsel390; form, picker dan master di editor kanan existing. Seluruh financial POST browser dimock, sedangkan PHP tests menjalankan flow database terisolasi. Ada tabel horizontal scroll untuk menjaga nominal lengkap. Tidak ada referensi final form cicilan khusus; tidak ada klaim pixel-perfect. Master PNG dan shell Green Premium lama dipertahankan.

## Kinerja / data nyata / keamanan

Pengukuran terakhir [runtime.json](../../evidence/weekly-installment-master/2026-12-17/runtime.json): respons PREPARING 0.834s; READY lewat managed worker 3.260s; warm reads 0.262-0.382s; peak requester 85,983,232 bytes. Ini pengukuran CLI lokal saat QA, bukan browser SLA atau benchmark kontrak besar. Registry aktual masih0 master; tidak diisi data ilustrasi.

Halaman/register/AP lookup memakai worker display existing (512MiB/max-jobs1), encrypted actor/source/version-bound cache dan bounded polling. Key asing diabaikan agar tidak menggandakan cache. Queries memilih latest/approved slots; loan rows dibaca chunk20 dan plan proof cache dibatasi. Catalog context dipakai ulang dalam satu command, tanpa SAP per baris/full sync. Validasi save/approval authoritative tetap dapat lebih lambat; bukti tidak dipangkas. Tidak menambah pool worker atau buffer database.

Fingerprint lima tabel finansial sebelum/sesudah sama: cash_workflows7, cash_snapshots0, bank_transactions649, reconciliation_cases786, approved_statement_snapshots14. Pemeriksaan nyata hanya read, tidak membuat/approve master nyata. Security: sumber company/source/environment/CompanyDB/currency dan rekening aktif valid; server RBAC, stale version, role/SoD, source authentication, Decimal, CSRF/source revision, source freshness dan immutable audit/snapshot tetap berlaku.

## Audit / batasan / rollback

**SAP strictly read-only**. Tidak ada bank execution/posting atau SAP business write. Native cash.created/cash.transitioned/cash.weekly_comment/cash.snapshot_completed dan display preparation merekam versi/actor/hash. completion.json adalah engineering audit terautentikasi atas manifest, bukan finance approval.

Batasan jujur: input jadwal manual dari referensi sumber; tidak ada amortisasi, parser dokumen lender atau pengesahan hukum otomatis. Wajib ada rekening aktif dengan mapping valid. Maksimal120 baris/master,10 roots/page,100 riwayat dan2.000 versi/actual relevan sebelum explicit error; tidak ada truncation/deletion diam-diam. Tidak ada multi-client simultaneous load test atau persetujuan SLA numerik. Actual data acceptance menunggu data Finance yang nyata; tidak digunakan sebagai alasan mengisi angka kosong dengan nol.

Rollback hanya hunk/new files continuation ini. owned-existing.patch sudah lolos reverse-check terhadap working tree; preimages.zip dan documentation-preimages.zip tersedia. Jangan restore seluruh file shared, menghapus real master/plan/snapshot/audit/bindings, flush cache, purge queue, atau menimpa Closing/implementasi budget sebelumnya. Tidak ada migrasi atau deployment yang perlu dijalankan pengguna.
