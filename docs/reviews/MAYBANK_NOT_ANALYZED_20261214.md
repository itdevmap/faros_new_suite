# Maybank: diagnosis Belum dianalisis

Scope sebelum tindakan tercatat di `docs/evidence/maybank-not-analyzed/2026-12-14/scope.md`. Menu terkait: Bank Matching / Maybank, publikasi Rekening Koran dan worker rekonsiliasi asli. Tidak ada perubahan runtime aplikasi, tabel/relasi/migrasi, izin, kebijakan matching atau approval. Seluruh perubahan AR/AP, layout, shared payload/storage, controllers dan provider dari pekerjaan lain dipertahankan. 38 migrasi existing sudah diterapkan pada pemeriksaan awal; tugas ini tidak menjalankan migrasi.

Temuan awal 14 Desember pukul 17.23-17.25 WIB:

- Maybank PMI / sumber 3 / rekening 10 / Production memiliki satu mutasi keluar Rp35.000 pada 1 Desember, ID teknis `45103d31-25fa-47ef-bf56-dae4b13eaaf2`.
- Current state `UNMATCHED / DRAFT`, result null, tanpa kasus finansial. Label Belum dianalisis sesuai kondisi ini.
- Run `83193e53-9349-4531-b985-d63ad769d70b` selesai 13 Desember pukul 23.13 WIB dengan total/processed 0. Rekening koran `5c2b5616-4497-4a35-b1cb-ce98c735b90a` baru disetujui 14 Desember pukul 17.17.03 WIB. Jadi analisis kosong sebelumnya terjadi sebelum mutasi ini diterbitkan.
- Job publikasi existing ID 740 terikat source 3/account 10 dan belum reserved. Worker rekonsiliasi dan supervisornya berhenti; tidak ada cooperative stop file. Waktu/sebab penghentian worker belum terbukti. Job antre tidak sama dengan analisis selesai.
- Workbench terautentikasi sudah meminta analisis (`automatic=true`, `needRequest=true`). Tidak ditemukan bukti kesalahan pembacaan nominal maupun kebutuhan mengganti flag UI. Akun lain yang memiliki mutasi pada pemeriksaan agregat tidak mempunyai baris tanpa result.

Pemulihan pukul 17.26 WIB menggunakan `SmartBankMatching.refresh` original untuk account 10, snapshot `71908a44-119e-4ea3-8ed9-4ff841f91f8b`, cut-off 12 Desember, actor existing yang memiliki hak. Run kandidat `2bb3c2c7-914d-4338-a56f-8924966cf578` diantrekan ke antrean original; supervisor original diaktifkan lewat `ManagedWorkerLauncher.ensure`. Tidak ada penghapusan job, pemindahan antrean, penggantian hasil, force-kill, penambahan hak atau bypass kapasitas. Recovery audit `b4211b75-e20a-4e92-bc5c-c8c43b11ec06` autentik. Job otomatis yang sudah diotorisasi sebelumnya dapat melanjutkan sesuai kebijakan tersign aslinya; permintaan kandidat tidak memberikan approval baru.

Alur relasi existing: approved statement -> canonical bank transaction -> matching run/result -> current state -> workflow/reservasi/alokasi jika memenuhi aturan asli. Tidak ada ERD atau data dictionary baru. Ownership hanya helper recovery, laporan/panduan, bukti dan append dokumentasi milik tugas. Rollback tidak menghapus run/result/audit/history; jangan mematikan worker yang sehat atau menimpa pekerjaan lain demi mengembalikan keadaan insiden.

Hasil akhir terautentikasi dan health worker dicatat pada `status-latest.json` / `verification.json` setelah proses original selesai. Pengujian terfokus menggunakan empat tes existing SmartBankMatchingV2, 27 assertions PASS: request idempotent/provisional, tidak double reserve, hak actor dicabut dan snapshot lebih baru menolak eksekusi. Tidak ada tes modul lain, canonical UAT update atau klaim SAP live. Upaya diagnosis awal salah nama kolom/schema dikoreksi sebelum recovery; bukan temuan kerusakan data dan bukan pass pengujian.

Tidak ada perubahan UI sehingga screenshot desain baru tidak diperlukan. Panduan: [status analisis Maybank](../guides/MAYBANK_ANALYSIS_STATUS.md). Bukti meliputi agregat awal, identitas mutasi tanpa PII, status workbench, audit recovery dan hasil signed. Pertahankan nominal/status asli meskipun hasilnya perlu review atau unmatched.

Hasil terverifikasi pukul 17.29 WIB: run original selesai pukul 17.28 WIB, 1/1 mutasi. Status Matched / UNIQUE_EXACT_PROVISIONAL, kandidat pertama 90 poin dan seluruh hard constraints true sesuai kebijakan tersign yang berlaku; kandidat kedua berbeda nominal. Satu reservasi ACTIVE Rp35.000 terautentikasi, workflow READY_FOR_REVIEW, final allocation 0 pada pemeriksaan. Hasil/candidate hashes dan state ditinjau dengan verifier original. Worker dan supervisor sehat; tidak lagi Belum dianalisis. Ini hasil pencocokan, bukan klaim approval atau SAP posting.

Helper status awal yang memilih detail memicu persiapan display partner original setelah kandidat muncul, lalu ditolak transaksi read-only. Status akhir memakai reader daftar tanpa selected detail, tetap dengan verifikasi state/run/result asli dan tanpa pengantrean display. Tidak ada bypass verifikasi finansial.
