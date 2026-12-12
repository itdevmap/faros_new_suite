> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank workbench dan approval otomatis — hasil 19 November 2026

Sudah diterapkan pada aplikasi lokal. Rekonsiliasi Bank → Matching memakai daftar dan detail dua panel, status Matched/Unmatched/Perlu Review, rekomendasi SAP yang dapat dijelaskan, bukti asli, alokasi dan riwayat approval. Pasangan exact unik yang memenuhi seluruh syarat diproses sampai approval FAROS oleh worker tanpa klik keuangan pengguna. Tekan Ctrl+F5 sekali untuk mengambil aset terbaru.

Keputusan pengguna: **“Sekaligus ubah aturan approval keuangan”**, kemudian **“tanpa batas nominal, selama seluruh syarat terpenuhi, untuk seluruh sumber dan perusahaan tidak terbatas pada perusahaan tertentu”**. Direktif global aktif, tanpa allowlist perusahaan/sumber dan tanpa plafon nominal; event `65ae8a40-fc4f-4b53-8641-d8d5ef1986ae` ditandatangani. Pelaksana tetap membutuhkan hak perusahaan dan setiap tahap workflow. Tidak ada grant role baru atau posting bisnis SAP. Runtime tersedia adalah lokal dengan sumber Testing; independensi Production tetap dipertahankan dan belum ada verifikasi/deployment Production.

| Bukti final | Hasil |
|---|---|
| Backend terfokus | 80 tes unik / 577 assertions pada hasil terakhir per tes; 81 eksekusi sukses / 594 assertions, 0 failures/errors/skips |
| Browser native terisolasi | 23 checks PASS, 8 PNG pada1672/1440/1024/390px |
| Positive automatic approval | Data sintetis:1 case approved,1 final allocation,1 approved reconciliation snapshot; tidak ada POST tombol submit/review/approve pengguna |
| Data SMA existing |259 canonical source rows dan current states terautentikasi;252 Perlu Review,7 Unmatched |
| Dampak finansial aktual |0 cases / 0 allocations / 0 reconciliation snapshots; tidak ada yang dipaksakan match |
| Schema |28 migrations /64 tables pada masing-masing schema, tanpa perubahan migrasi |
| Audit lengkap |Lokal 4409 events valid; Testing 100720 events valid |

252 transaksi aktual memiliki kandidat tetapi gagal satu atau lebih hard constraints;7 belum memiliki kandidat andal. Skor nominal/tanggal bukan bukti referensi unik atau approval. Sistem memang mempertahankan status tersebut sampai bukti lengkap; kemampuan auto-approval positif dibuktikan terpisah menggunakan fixture yang lengkap. Dua matching run otomatis pada konteks statement Oktober dan snapshot UI terbaru masing-masing menyelesaikan259/259 transaksi; antrean terkait sudah kosong.

Perpindahan transaksi menghindari pembacaan ulang payload SAP besar. Pengukuran render controller+Blade aktual setelah aktivasi: first sample 0.388s; lima pengulangan 0.169–0.190s, peak34MiB,0 raw snapshot payload queries. Ini pengukuran CLI berwenang, bukan klaim latensi browser aktual. Browser sintetis native mencatat 0.409–0.552s dari klik sampai selesai. Perbaikan antrian klik terbaru dari pekerjaan performa sebelumnya dipertahankan.

Scope dampak: Bank Matching/Manual, status/progres, approval individual/batch dan evidence alokasi; dependensi langsung statement approved, snapshot SAP, source/company/revision, permission, hold/reservasi/capacity/cut-off, audit. Tes lama yang relevan dijalankan bersama tes otomatis baru; tidak ada sweep modul tak terkait. Delta pagination memastikan transaksi detail di luar halaman daftar tetap menjadi target alokasi yang benar; backend dan browser native memeriksanya. Approval masih memakai ReconciliationWorkflow asli, snapshot final dan alokasi asli. Bank tidak otomatis melunasi AR/AP atau menghitung invoice/payment pendukung dua kali.

Negatif meliputi missing reference, kandidat ambigu, hold, returned/rejected case, konflik/double allocation, stale source/snapshot/revision, policy berubah/dinonaktifkan, revoke authority, company grant, cap konfigurasi, cutoff dan namespace. GET tidak membuat case/alokasi. Endpoint POST memakai auth/CSRF/source revision. Publication hooks berjalan setelah commit, finalizer bertahap100 hasil, idempotency dan original locks tetap berlaku.

Pengujian awal menemukan dua hal yang sudah dikoreksi: fixture endpoint memakai revision milik akun sebelumnya sehingga409 yang benar sempat dibandingkan403; fixture kini memilih konteks akun sendiri. Percobaan regresi berikutnya berhenti karena PDO cursor audit membuffer seluruh riwayat pada128MiB. Audit verifier kini memeriksa seluruh event dalam halaman1000 sambil mempertahankan lock/head/signature; boundary forgery, head tampering, trigger immutability dan dua-connection MVCC diuji. Percobaan tidak lengkap tidak diklaim PASS; bukti final adalah focused-final.xml, approval-policy.xml, pagination-delta.xml dan browser/results.json. Dua browser run sebelumnya21/21 tersimpan terpisah; final23/23 juga mencakup transaksi di luar halaman daftar.

Worker rekonsiliasi diganti secara kooperatif dari27396 ke9424; web17112, SAP21352 dan intake9760 dipertahankan. Testing browser/worker/server milik QA berhenti, direktif Testing QA dinonaktifkan, identitas QA dipensiunkan dan bukti finansial/auditnya dipertahankan. Direktif aktual lokal tetap aktif. Seluruh pemeriksaan lint dan Blade warm selesai.

Keterbatasan: hasil teknis bukan persetujuan UAT bisnis atau benchmark produksi15.000 transaksi/10pengguna. Sumber/perusahaan yang belum tersedia memerlukan bukti dan kewenangan sendiri; global policy tidak menambahnya. Gmail tetap menunggu konfigurasi sesuai keputusan pengguna. Data aktual yang belum memenuhi syarat tetap perlu kelengkapan bukti/review. Checklist UAT canonical tidak diubah.

[Panduan pengguna](../guides/bank-workbench-automation.md) · [Arsitektur, hubungan dan data dictionary](../architecture/bank-workbench-automation.md) · [File perubahan](bank-workbench-changed-files.md) · [Ringkasan bukti](../../evidence/bank-workbench/2026-11-19/verification-summary.json) · [Screenshot](../../evidence/bank-workbench/2026-11-19/index.html) · [Source ZIP](../../evidence/bank-workbench/2026-11-19/review-source.zip).

Rollback: nonaktifkan direktif global terlebih dahulu melalui service berwenang; matikan flag workbench bila ingin tampilan sebelumnya. Pertahankan approval/snapshot/alokasi/audit yang sudah sah. Source baseline dan patch tersedia untuk membalik hanya delta milik tugas ini setelah membandingkan hash terbaru; jangan reset database atau mengubah keputusan manusia. User sudah memberi otorisasi implementasi dan approval otomatis secara eksplisit; pengiriman ini tidak meminta persetujuan per fase ulang.
