> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS V2 — PHASE A execution plan

Tanggal: 18 November 2026 (Asia/Jakarta). Authority: master prompt terlampir, enam jawaban pengguna di `00-user-decisions.md`, lalu “jalankan sampai selesai saya mau tidur”.

## Scope dan gate

Selesaikan audit repository dan database secara read-only, pemetaan existing/target dan dependensi, rancangan Smart Matching/Command Center, rencana pengujian/benchmark, risiko, file impact, manual review serta scope implementasi yang konkret. PHASE A hanya dokumentasi/rancangan; master prompt bagian 22/24 meminta berhenti sebelum PHASE B untuk persetujuan scope. Tidak menafsirkan permintaan menyelesaikan pekerjaan sebagai approval atas scope implementasi yang belum dihasilkan.

## Ownership

Own: `docs/faros-v2/**` (18 dokumen bernomor yang diwajibkan, keputusan, index, plan, evidence teknis yang aman), satu entri append-only milik PHASE A pada `docs/DECISION_LOG.md` dan `docs/HANDOVER_LOG.md`. Preserve seluruh perubahan agen lain. Tidak memiliki file app/runtime, migrasi, config, kredensial, financial records, UAT JSON, browser utama atau worker existing. No Git/.git tersedia pada pemeriksaan sesi ini; gunakan inventaris SHA256 sebelum/sesudah sebagai pengganti evidence perubahan, bukan klaim commit.

## Acceptance criteria

1. Klasifikasikan setiap komponen master prompt sebagai REUSE / EXTEND SAFELY / ADD NEW / NO CHANGE, dengan lokasi kode dan keterbatasan.
2. Semua 18 dokumen sesuai kode aktual; pisahkan temuan current run, evidence historis, rancangan dan hal belum diverifikasi.
3. Invariant CSV, isolation, hard constraints, capacity/concurrency, status, approval, snapshot, cut-off dan WC terdokumentasi, termasuk negative tests.
4. Gunakan keputusan SMA Testing, ±7 hari, daily/monthly, approval individual/batch, estimasi 15.000 transaksi/bulan dan 10 pengguna bersamaan.
5. Tidak mengubah runtime/schema/finansial/permission, menjalankan SAP sync, melakukan login SAP, membuka fase bisnis, deployment atau mengklaim live/UAT/benchmark pass.
6. Audit database hanya SELECT metadata/counts teknis tanpa raw business/customer/bank/credential/session contents. Jangan mencetak konfigurasi privat. Catat kegagalan dengan aman.
7. Verifikasi dokumen/link/evidence/inventory; pemeriksaan runtime cukup introspeksi routes/migration read-only dan health, bila tersedia. Tidak menjalankan full application sweep atau tes finansial yang menulis data sebagai bagian dokumentasi.

## Impact / evidence

Menu berubah: tidak ada. Menu yang diaudit karena scope V2: Dashboard, Rekening Koran, Bank, AR, AP, WC, SAP, Admin/Approval/Audit dan Reports. Ini audit dependensi repository menyeluruh sesuai master prompt, bukan blanket regression pass. Fokus mendalam pada CSV → canonical transaction → Bank candidate/allocation → approval/snapshot dan konsumen langsung. Screenshot: inspeksi reference tersedia dan tautkan capture historis bertanggal; jangan label sebagai current-run screenshot. Semua batas live/Production dicatat.

## Rollback

Dokumentasi saja: hapus/revisi hanya dokumen dan entri milik PHASE A setelah memeriksa hash/perubahan paralel. Jangan restore seluruh log, app, database atau direktori bersama. Tidak ada migration up/down, schema/data reset, penghapusan audit/snapshot atau penutupan browser/worker existing.
