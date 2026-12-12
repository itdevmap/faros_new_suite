> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- BANK_WORKBENCH_APPROVAL_20261119 -->
# Keputusan terbaru ? 19 November 2026

Pengguna meminta status Matched/Unmatched/Need Review, rekomendasi SAP, tampilan dua panel mengikuti gambar kedua dan langsung match tanpa pemrosesan pengguna jika seluruh syarat sesuai. Jawaban klarifikasi **?Sekaligus ubah aturan approval keuangan?** mengotorisasi otomatisasi approval FAROS juga. Jawaban berikutnya **?tanpa batas nominal, selama seluruh syarat terpenuhi, untuk seluruh sumber dan perusahaan tidak terbatas pada perusahaan tertentu?** menetapkan direktif global tanpa allowlist perusahaan/sumber dan tanpa plafon nominal.

Keputusan ini menggantikan batas ?tidak mengizinkan auto-approval? pada proposal awal nomor2 di bawah. Kewenangan pelaksana pada setiap perusahaan, bukti terverifikasi, exact unik, kapasitas, cut-off, hold dan audit tetap wajib; tidak ada grant hak baru atau posting bisnis SAP. Runtime tersedia saat implementasi adalah lokal / sumber Testing dan tetap menggunakan kewenangan single-actor Testing yang sudah disetujui; aturan independensi Production tidak dilewati. Technical tests tidak mengubah checklist UAT. Lihat [delivery](../reviews/bank-workbench-delivery.md) dan [panduan](../guides/bank-workbench-automation.md).
<!-- /BANK_WORKBENCH_APPROVAL_20261119 -->

# FAROS V2 — keputusan pengguna, 18 November 2026

Status: klarifikasi kebutuhan untuk PHASE A (audit dan rancangan). Belum merupakan persetujuan scope PHASE B, pembukaan gate bisnis existing, deployment, atau hasil UAT.

## Scope, ownership, acceptance, rollback

Scope perubahan saat ini hanya pencatatan jawaban pengguna atas enam pertanyaan master prompt, termasuk klarifikasi kapasitas pemakaian. Ownership: file ini dan entri tambahan milik klarifikasi FAROS V2 pada `docs/DECISION_LOG.md`. Tidak mengubah runtime, database, konfigurasi, permission, SAP, atau checklist UAT.

Acceptance: keputusan 1–6 tercatat sesuai jawaban; kapasitas diberi label perkiraan pengguna, bukan hasil benchmark; tidak mengklaim audit lengkap, benchmark, atau pengujian bisnis selesai. Verifikasi berupa pembacaan ulang dokumen. Rollback perubahan kapasitas: kembalikan hanya paragraf kapasitas milik perubahan ini setelah memeriksa perubahan paralel; pertahankan keputusan 1–5 dan riwayat klarifikasi. Tidak ada dampak migrasi atau hubungan tabel.

## Keputusan yang dikonfirmasi

| No. | Topik | Keputusan pengguna dan batasnya |
|---|---|---|
| 1 | Pilot | Pengguna menjawab “Iya pakai SMA testing” atas usulan SMA Testing / Oktober 2026 / CSV existing 259 transaksi. Verifikasi ulang ketersediaan dan identitas bukti pada audit; jangan mengubahnya menjadi klaim lulus UAT. |
| 2 | Auto-match | Setuju usulan: transaksi exact, seluruh hard constraints terpenuhi, tidak ada konflik dapat otomatis menjadi Matched yang menunggu review/approval. Finalisasi tetap mengikuti approval existing. Tidak mengizinkan posting SAP atau auto-approval. |
| 3 | Toleransi tanggal | ±7 hari, menggantikan usulan ±3 hari kalender untuk pencarian kandidat. Bukan toleransi nominal atau pembebasan hard constraints. Usulan nominal exact untuk auto-match tetap menjadi dasar rancangan; selisih biaya bank direview. |
| 4 | Frekuensi statement | “Bisa harian bisa bulanan untuk semua rekening.” Seluruh rekening perlu mendukung kedua frekuensi. Ini belum menentukan deadline, kalender kewajiban, atau bukti rekening tanpa mutasi; jangan langsung menandai missing berdasarkan asumsi tersebut. |
| 5 | Approval | Mendukung per transaksi dan batch per rekening/periode. Eligibility, permission, exception, bukti, capacity dan audit tetap diperiksa per transaksi. |
| 6 | Kapasitas pemakaian | Perkiraan pengguna: sekitar 15.000 transaksi per bulan, bervariasi, dan sekitar 10 pengguna bersamaan. Angka menjadi dasar rencana benchmark, bukan batas maksimum produk atau bukti performa. |

## Poin 6 — kapasitas pemakaian dikonfirmasi sebagai perkiraan

Provenance: setelah meminta penjelasan arti beban operasional, pengguna menjawab pada 18 November 2026: “jumlah transaksi bisa bervariant -+15.000 transaksi per bulan , jumlah pengguna bersamaan -+10 orang bersamaan”. Status sebelumnya belum diketahui kini terselesaikan oleh jawaban langsung ini.

Interpretasi sesuai pertanyaan: sekitar 15.000 baris transaksi bank per bulan secara keseluruhan dan sekitar 10 staf memakai FAROS pada waktu bersamaan. Target master prompt 13 perusahaan / 60+ rekening tetap berlaku. Distribusi per rekening/hari, puncak upload, jumlah dokumen kandidat SAP dan campuran aksi pengguna belum diukur; jangan menganggap volume rata-rata sebagai beban puncak atau 10 sesi sebagai 10 aksi matching identik. Benchmark perlu mencakup alur terkait dan konflik alokasi bersamaan dengan data uji terisolasi. Ini masukan rencana benchmark PHASE A; belum ada benchmark dijalankan atau performa produksi diverifikasi.

## Impact dan kelanjutan

Menu sasaran rancangan: Rekening Koran, Rekonsiliasi Bank/Matching Workspace, Exception, Approval dan Command Center. Dependensi langsung: SAP Sync/source isolation, snapshot/audit/permissions, lalu konsumen AR/AP dan Working Capital sesuai dependency matrix. Belum ada flow aplikasi yang diubah atau dites dalam pencatatan ini; tidak menjalankan sweep modul.

Master prompt bagian 22 dan 24 meminta PHASE A menghasilkan audit, dependency matrix dan scope konkret, kemudian menunggu persetujuan scope sebelum PHASE B. Dokumen ini hanya input audit tersebut. Pertahankan hasil dan gate pekerjaan Dashboard/SMA existing; baca status terbaru sebelum audit, jangan menganggap catatan historis sebagai kondisi terkini.
