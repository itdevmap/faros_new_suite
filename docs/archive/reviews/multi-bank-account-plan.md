> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multi bank account — scope dan rencana audit

Tanggal: 17 November 2026 (Asia/Jakarta). Status: AUDIT_ONLY; belum ada persetujuan implementasi setelah review temuan.

## Instruksi dan klarifikasi

Lampiran pengguna: `C:/Users/ghear/.codex/attachments/a009e8f4-0265-45bf-8d5b-fcdee5886646/Pasted text.txt`, Fix Multi Bank Account per Company. Pengguna meminta membaca dahulu dan mengajukan pertanyaan sebelum meninggalkan kantor. Jawaban tertulis: rekening kedua gagal ditambahkan dan tidak muncul di dropdown; setiap rekening mempunyai GL SAP sendiri; tidak ada sesi Codex lain yang aktif.

Step 11 lampiran meminta audit, identifikasi penyebab, minimal change plan, rancangan migration aman bila perlu, dan regression matrix dahulu; perbaikan Testing sesudah temuan/rencana diverifikasi. AGENTS.md mewajibkan approval tertulis untuk melewati gate. Tahap ini menyiapkan hasil konkret untuk review; tidak mengubah runtime, schema, user grants, rekening nyata, atau SAP.

## Scope dan ownership sebelum penulisan probe

- Dimiliki tahap audit: dokumen `docs/reviews/MULTI_BANK_ACCOUNT_*.md`; `docs/evidence/multi-bank-account/2026-11-17/`; satu test diagnostik `faros-app/tests/Feature/MultiBankAccountAuditTest.php`; entri tambahan status/decision/handover setelah audit.
- Runtime yang dibaca saja: intake controller/service/form/JS; global source middleware/context; AccessControl; security administration; Gmail; parsing/evidence/approval; bank reconciliation; Working Capital; reporting; migrations dan models.
- Testing menggunakan TestDatabaseGuard existing dan DatabaseTransactions; semua SAP HTTP difake dan stray requests dilarang. Tidak menjalankan browser fixture, migrasi, truncate, seed lokal, perubahan kredensial atau grant nyata.
- Git tidak tersedia di PATH dan repository tidak memiliki `.git` yang terlihat pada pemeriksaan awal. Gunakan inventori SHA256 runtime sebelum/sesudah dan simpan hash migration; tidak mengklaim commit/git diff.

## Acceptance tahap audit

1. Buktikan index database aktual dan jalur create account, bukan mengasumsikan UNIQUE(company_id).
2. Pisahkan kegagalan register, filter sumber, dan permission upload; jangan menamai dugaan sebagai root cause terkonfirmasi.
3. Probe Testing: satu/lima rekening, tiga pada bank sama, source context aktif, masing-masing GL berbeda, dropdown terotorisasi dan admin tanpa hak upload, duplikat/asosiasi source salah, inactive, missing cut-off.
4. Catat kekurangan terhadap seluruh 20 kasus lampiran dan usulkan perubahan minimum dengan ownership, dampak schema, ERD/dictionary proposal, audit, manual, screenshots dan rollback.
5. Pastikan runtime/migration lokal tidak berubah dan audit chain valid; hasil Testing tidak mewakili live SAP/UI UAT.

## Rollback tahap audit

Tidak ada perubahan runtime/schema untuk di-rollback. Test berada dalam transaksi Testing yang di-rollback otomatis; jangan menghapus history atau reset tabel. Dokumen/evidence dipertahankan sebagai histori. Jika tahap implementasi disetujui nanti, arsipkan source yang dimiliki sebelum edit dan lakukan repair maju untuk data/history, bukan restore shared files wholesale.

## Baseline read-only

Kedua schema loopback port3307 memiliki17 migration dan audit chain valid. Local:1company,1SAPsource,1bankaccount,2activeusers; financial imports/transactions/snapshots/workflows/reports kosong. User1 memiliki konfigurasi admin/source, user2 dapat melihat statement perusahaan1; keduanya tidak mempunyai upload company scope. Angka ini adalah pengamatan saat audit, bukan bukti financial/SAP live.
