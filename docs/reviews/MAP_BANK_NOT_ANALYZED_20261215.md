# Penyebab status Belum dianalisis pada MAP

Pemeriksaan 15 Desember 2026, sekitar 09:12-09:15 WIB. Scope MAP, company 4, SAP source 4, source version 4, Production. Ini diagnosis atas data FAROS dan bukti snapshot tersimpan, bukan pemanggilan SAP live atau perbaikan konfigurasi.

**Temuan utama: seluruh 33 mutasi pada empat rekening MAP belum mempunyai hasil matching karena engine gagal pada pemeriksaan mata uang lokal GL (`BANK_GL_CURRENCY_UNPROVEN`). Worker aktif; menyalakan worker atau menunggu antrean saja tidak menyelesaikan hambatan ini.**

## Rincian per rekening

| Rekening | Mutasi | Belum dianalisis | Hasil matching tersimpan | Kegagalan terakhir, WIB |
|---|---:|---:|---:|---|
| BCA ******490511, akun 12 | 7 | 7 | 0 | 15 Desember, 08:51:30 |
| BCA ******403535, akun 13 | 4 | 4 | 0 | 14 Desember, 21:18:10 |
| CIMB ******610300, akun 14 | 2 | 2 | 0 | 14 Desember, 21:18:16 |
| PANIN ******070059, akun 15 | 20 | 20 | 0 | 14 Desember, 21:18:22 |
| **Total** | **33** | **33** | **0** | |

Keempat rekening koran mencakup 1-10 Desember 2026 dan berstatus approved. Seluruh 33 baris mutasi lolos pemeriksaan canonical bank evidence original; validasi hasil parsing dan hash snapshot rekening koran juga valid. Keadaan saat ini adalah `UNMATCHED / DRAFT`, dengan referensi hasil matching kosong. Ada current state awal untuk setiap baris, bukan current state yang hilang.

Kode tampilan `BankMatchingWorkbench::build()` mengganti label menjadi **Belum dianalisis** ketika status UNMATCHED tidak mempunyai hasil matching. Ini berarti belum ada evaluasi tersimpan; tidak membuktikan bahwa pasangan SAP tidak ada. Jumlah yang nantinya Matched, perlu review, atau benar-benar Unmatched belum dapat ditentukan dari percobaan yang gagal ini.

## Rantai penyebab yang terverifikasi

1. Mata uang seluruh rekening adalah IDR. Mapping GL ditemukan di ChartOfAccounts snapshot dan masing-masing mempunyai `AcctCurrency=IDR`; tidak ditemukan konflik field Currency pada keempat mapping tersebut.
2. Baris jurnal untuk GL tersebut memakai `FCCurrency=null`. Pemeriksaan ini mencakup aktivitas 1 Januari-10 Desember 2026 sesuai window snapshot; bukan hanya jumlah transaksi bank 1-10 Desember. Jumlah baris GL yang diperiksa per rekening: 36, 326, 27 dan 692. Semua mempunyai FCCurrency null.
3. Untuk jurnal tanpa FCCurrency, engine harus mengetahui mata uang lokal perusahaan agar nilai Debit/Credit dapat dibaca pada basis mata uang yang benar. Currency akun GL dan currency lokal perusahaan adalah dua bukti berbeda.
4. `config('sap.local_currencies.4')` bernilai null dan key source 4 tidak terdapat dalam registry konfigurasi tersebut. Registry runtime berasal dari `FAROS_SAP_LOCAL_CURRENCIES_JSON` melalui `config/sap.php`.
5. Karena currency lokal tidak terbukti sama dengan IDR, `BankReconciliation::lines()` melempar `BANK_GL_CURRENCY_UNPROVEN`. Pemanggilan ulang fungsi original dalam transaksi database read-only mereproduksi kegagalan pada keempat rekening, menggunakan snapshot yang telah diautentikasi sepenuhnya oleh `SnapshotEvidence::readBank()`.
6. Kegagalan terjadi saat membangun kandidat GL, sebelum engine menetapkan total mutasi dan menyimpan hasil evaluasi per mutasi. Semua run mempunyai processed=0, total=null dan nol immutable result. Tidak tepat menyebutnya proses selesai dengan nol transaksi atau hasil pencocokan yang memang selisih.

Guard ini melindungi pembacaan nilai mata uang; menghapus guard atau menganggap semua jurnal kosong sebagai IDR akan melemahkan pemeriksaan bukti. Temuan spesifiknya adalah konfigurasi currency lokal sumber MAP yang belum lengkap. Bukti akun GL IDR saja belum menjadi verifikasi tersendiri bahwa local currency seluruh company SAP adalah IDR.

## Riwayat proses dan antrean

- Rekening koran disetujui 14 Desember pukul 21:13:48, 21:14:02, 21:14:15 dan 21:14:27 WIB.
- Snapshot SAP MAP 2026 diterbitkan 14 Desember pukul 21:17:05 WIB, period 1 Januari-14 Desember 2026, ID `b61078dc-dbaa-4681-a623-96f8b8325132`. Snapshot ini mencakup periode rekening koran. Snapshot MAP 2025 yang lebih lama bukan snapshot yang dipakai oleh run gagal tersebut.
- Empat run awal diminta sekitar 21:17:58-21:17:59 WIB dan benar-benar dijalankan. Semua gagal pukul 21:18:04-21:18:22 WIB dengan kode currency yang sama.
- BCA akun 12 mempunyai dua percobaan tambahan pada 15 Desember, selesai gagal pukul 08:48:05 dan 08:51:30 WIB. Keduanya memakai cutoff 14 Desember; run awal memakai cutoff 10 Desember. Pergantian cutoff tidak mengatasi bukti currency yang hilang.
- Enam identitas run dan enam signed event `matching.failed` berhasil diautentikasi. Tidak ada immutable matching result MAP dari run mana pun untuk 33 mutasi tersebut.
- Pada observasi 09:15 WIB, worker rekonsiliasi dan supervisor aktif, supervisor failures=0, tidak ada cooperative stop, dan antrean bank_matching/reconciliation_batches kosong. Ini menunjukkan job telah dikonsumsi dan run-nya gagal, bukan sedang menunggu worker mati.
- `SmartBankMatching::execute()` menangkap kegagalan domain dan mencatatnya di matching run/audit. Karena itu tidak harus ada entri Laravel failed_jobs untuk kegagalan ini. Entri failed_jobs lama yang terlihat berasal dari pekerjaan persiapan tampilan 13 Desember, bukan bukti penyebab mutasi MAP ini.

Ada temuan presentasi terpisah: `BankMatchingAutomation::state()` masih menghasilkan `queued` untuk keenam run, karena membaca event automation_requested/progress/completed/blocked dan tidak membaca matching.failed. Nilai tersebut bukan bukti bahwa job masih ada di antrean. Status run asli adalah failed; panel progress juga mempunyai akses ke error_code tetapi pesan currency yang digunakan bersifat umum. Label baris Belum dianalisis benar untuk ketiadaan hasil, namun belum menjelaskan kegagalan pada level run secara spesifik.

## Tindak lanjut yang tepat

1. Verifikasi local currency company MAP dari pengaturan SAP yang berwenang. Apabila terkonfirmasi IDR, lengkapi entry source 4 pada konfigurasi local currency FAROS sambil mempertahankan entry source lain. Jangan menyimpulkan currency lokal hanya dari rekening bank.
2. Pastikan web dan worker memakai konfigurasi yang sama; muat ulang konfigurasi/proses dengan mekanisme kooperatif original setelah perubahan yang terverifikasi. Worker sudah sehat pada pemeriksaan ini.
3. Buat permintaan analisis baru melalui alur rekonsiliasi original untuk masing-masing rekening dan cutoff yang sesuai. Memperbarui status halaman hanya membaca hasil; mengaktifkan worker saja tidak mengisi konfigurasi yang hilang.
4. Verifikasi processed/total, hasil per mutasi dan signed audit. Nilai Matched/review/unmatched harus mengikuti bukti dan gate original; jangan mengganti label menjadi Matched untuk menghilangkan pesan.
5. Perbaikan presentasi yang disarankan: tampilkan status gagal dan alasan currency pada baris/progress yang terkait, serta selaraskan status automation dengan kegagalan run. Validasi kelengkapan currency saat onboarding sumber akan mencegah kasus serupa.

Pemeriksaan ini tidak mengubah konfigurasi, meminta analisis baru, mengubah status transaksi, menyalakan/menghentikan worker atau melakukan approval. Tidak ada penulisan maupun permintaan HTTP ke SAP. Konfigurasi dan presentasi di atas adalah tindak lanjut yang diperlukan, belum dinyatakan telah diperbaiki.

## Bukti, pengujian dan handover

- Scope/ownership/acceptance/rollback sebelum helper: [scope](MAP_BANK_NOT_ANALYZED_SCOPE_20261215.md).
- Helper: `scripts/map-bank-analysis-diagnose.php`, mode inventory/currency, exact local schema guard, actor view ACL, namespace MAP Production eksplisit, SET SESSION TRANSACTION READ ONLY, larangan stray HTTP dan output allowlist tanpa account number penuh, memo, raw queue payload atau exception stack.
- Bukti utama: [inventory](../evidence/map-bank-not-analyzed/2026-12-15/inspection-021510.json), [currency dan canonical evidence](../evidence/map-bank-not-analyzed/2026-12-15/currency-proof-021537.json), [10 pemeriksaan konsistensi](../evidence/map-bank-not-analyzed/2026-12-15/verification.json). Dua observasi awal tetap disimpan sebagai provenance.
- Manifest berisi hash artefak diagnosis. Completion mencatat signed engineering audit oleh system, bukan mengatribusikan pemeriksaan kepada login manusia atau menyatakan approval bisnis. Penulisan terbatas pada metadata engineering tersebut, setelah inspeksi database read-only selesai; lihat completion.json di direktori bukti.
- PHP syntax check lulus; 10/10 pemeriksaan evidence lulus; 33 current-state proofs, enam run queued proofs dan enam failure proofs terautentikasi; empat pemeriksaan snapshot/canonical statement original lulus dan empat reproduksi guard memberikan error yang sama. Ini diagnosis teknis data tersimpan, bukan business UAT atau sertifikasi SAP live.
- Tidak ada perubahan kode aplikasi, schema atau relasi; 38 migrasi existing. Relasi tetap: approved_statement_snapshots -> bank_transactions -> bank_match_current -> bank_match_results -> bank_matching_runs -> sap_snapshots. Diagram/migrasi baru tidak diperlukan.
- Tidak ada UI yang diubah atau browser yang dioperasikan; screenshot penerimaan UI tidak berlaku untuk diagnosis database ini. Manual tindakan pengguna/admin terdapat pada tindak lanjut di atas. UAT checklist canonical tidak diubah.
- Rollback hanya artefak diagnosis ini, tanpa mengubah database/riwayat immutable atau pekerjaan awal-access recovery yang masih dirty. Akar historis mengapa konfigurasi MAP belum diisi tidak terbukti oleh inspeksi ini. Kesesuaian calon pasangan belum diuji karena analisis berhenti sebelum pencocokan.
