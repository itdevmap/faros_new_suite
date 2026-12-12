> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Perbaikan tumpang tindih daftar bank dan penjelasan skor

19 November 2026. Deskripsi panjang sekarang membungkus di dalam selnya; nominal dan status tidak ditabrak teks deskripsi. Tautan umum sebelumnya memakai `white-space: nowrap` sehingga mengalahkan pembungkusan pada sel tabel. Perbaikan dibatasi pada workbench Bank. Pada viewport maksimal1100px, daftar dan detail ditumpuk vertikal untuk menjaga keterbacaan. Kata status tidak dipotong di tengah.

Kandidat SAP sekarang memiliki **Rincian skor …/100**: tabel komponen/bobot/poin, jumlah poin tersimpan, rumus tanggal dan penjelasan bahwa skor tidak merupakan peluang kebenaran atau ambang approval. Presenter mengambil bobot dari matching run yang sudah diautentikasi; perubahan aturan baru tidak mengubah penjelasan skor historis. Algoritma, bobot, matching, permission, approval, global policy dan data finansial tidak diubah.

Contoh pada gambar telah diverifikasi dari kandidat aktual sumber1, bukan disimpulkan dari screenshot: **60 =30 nominal +0 referensi +20 hubungan dokumen +10 tanggal +0 mitra bisnis**. Selisih tanggal0hari. `strong_reference=false`, sedangkan tujuh pemeriksaan kandidat lainnya true. Oleh karena itu eligible=false dan Perlu Review tetap benar. Pada bobot default maksimum efektif90, karena10 poin mitra bisnis belum diberikan tanpa bukti identitas bank yang terverifikasi. Tidak ada ambang skor untuk approval; keunikan, seluruh hard constraints dan workflow tetap wajib.

| Bukti terfokus | Hasil |
|---|---|
| Backend: read view, custom pinned weights, navigasi, scope/permission, endpoint dan Bank HTTP terkait |8 tests /97 assertions PASS |
| Browser native dengan login dan worker terisolasi |38 checks PASS,10 PNG pada1672/1440/1024/935/390px |
| Regresi teks panjang |Baseline CSS menimbulkan3 pelanggaran batas sel; CSS final0 pada seluruh ukuran, termasuk status utuh dan sidebar diciutkan |
| Skor |Lima komponen berjumlah60 pada tiap ukuran; backend membuktikan bobot run50 tetap50 setelah aturan baru30 diterbitkan |
| Aktual SMA |6 render lengkap controller+Blade di128MiB menampilkan rincian skor tanpa error;259 provenance/state dan audit valid |
| Schema dan finance aktual |28 migrations /64 tables,0 cases /0 allocations /0 reconciliation snapshots; tidak ada migrasi atau mutasi keuangan aktual |

Screenshot browser menggunakan data sintetis Testing. Deskripsi dan nominal ekstrem dimasukkan hanya pada DOM untuk stress layout; tidak disimpan sebagai bukti keuangan dan tidak dianggap data SMA. Positive automatic approval asli pada fixture tetap1 case/1 allocation/1 snapshot; tidak ada POST tombol keuangan pengguna. Native filter status, page size, source revision, off-page detail, alokasi preview dan navigasi tetap lulus. Proses/identitas QA dihentikan/dipensiunkan dan direktif QA dinonaktifkan; riwayat bukti dipertahankan. Canonical UAT tidak diubah. Pengujian tetap terbatas pada menu dan dependensi langsung, bukan sweep aplikasi.

Tidak ada skema atau relasi baru. Tampilan memakai `bank_match_current → bank_match_results → bank_matching_runs.policy.weights` serta `bank_match_candidates.payload.confidence.components`, seluruhnya diautentikasi oleh mekanisme existing. Audit view dan finance existing dipertahankan; bukan perubahan aturan finansial sehingga tidak membuat event konfigurasi kebijakan baru. [Hubungan dan data dictionary existing](../architecture/bank-workbench-automation.md).

Percobaan browser pertama38/38 disimpan sebelum penyempurnaan tablet/status. Bukti final adalah folder `browser`, bukan `browser-attempt01`. Validasi memeriksa kotak teks tiap sel, bukan hanya overflow halaman, dan membandingkan CSS baseline/final pada DOM yang sama. Error sintaks quoting pada persiapan script QA dikoreksi sebelum browser pertama; tidak ada hasil browser gagal yang diklaim lulus.

[Panduan rinci skor](../guides/bank-recommendation-score.md) · [Bukti aktual](../../evidence/bank-layout-score/2026-11-19/actual-score.json) · [Bukti browser](../../evidence/bank-layout-score/2026-11-19/browser/results.json) · [Screenshot](../../evidence/bank-layout-score/2026-11-19/index.html) · [File perubahan](bank-layout-score-changed-files.md) · [Source ZIP](../../evidence/bank-layout-score/2026-11-19/review-source.zip).

Tekan **Ctrl+F5** untuk mengambil CSS terbaru. Tidak perlu matching ulang, upload ulang atau restart worker untuk perbaikan tampilan ini. Rollback: bandingkan hash terbaru lalu pulihkan hanya file milik perubahan ini dari baseline; pertahankan policy, state, approval, alokasi dan audit. Otorisasi pengguna sudah mencakup perbaikan; tidak ada permintaan approval fase baru.
