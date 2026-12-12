> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan setelah VPN terhubung

Gunakan aplikasi local di http://127.0.0.1:8871 dengan login biasa dan sumber global **SMA Testing**. Label Testing pada sumber SAP berbeda dari database QA terpisah yang dipakai pengujian. Tab browser dalam sesi yang sama berbagi pilihan sumber; gunakan sesi berbeda untuk sumber berbeda.

## Meninjau 259 transaksi SMA

1. Buka **Rekonsiliasi Bank → Matching** dan pilih rekening yang berisi 259 transaksi.
2. Pilih snapshot **1 September–7 November 2026**, awalan ID **54e43e72**, lalu cut-off **31 Oktober 2026**. Gunakan periode mulai1 Oktober untuk daftar transaksi Oktober. Snapshot ini berasal dari pembacaan SAP baru, termasuk bukti uang muka pembelian. [Buka pilihan lokal tersebut](http://127.0.0.1:8871/workspace/bank?mode=operational&tab=Matching&account_id=1&snapshot_id=54e43e72-d141-4101-85cf-1aa8bd83c84b&cutoff=2026-10-31&period_start=2026-10-01); login dan hak sumber tetap diperlukan.
3. Pencarian sudah selesai 259/259:252perlu review dan7belum mempunyai kandidat yang memadai. Tidak perlu mengunggah atau menyetujui ulang rekening koran semula.
4. Pilih transaksi di kiri dan periksa kandidat di tengah. Buka **Alasan & hubungan dokumen** untuk melihat nominal, currency, arah, tanggal, referensi dan JE bank leg. Confidence adalah ranking aturan, bukan probabilitas atau approval.
5. Pada251 kandidat yang seluruh buktinya memenuhi kecuali referensi otomatis, tersedia **Review Manual ke Draft**. Periksa bukti bank dan SAP terlebih dahulu, isi checkbox konfirmasi pemeriksaan, lalu buat draft. Nominal dan GL ditentukan ulang oleh server dari kandidat yang terautentikasi.
6. Draft menampilkan keterangan **Referensi belum cocok** untuk reviewer. Lanjutkan submit → review → approve sesuai izin, versi dan kebijakan pemisahan tugas yang berlaku. Pengecualian single-actor Testing mengikuti pengaturan yang sudah ada; tidak mengubah pemeriksaan bukti atau kapasitas.
7. Kandidat yang hubungan pembayaran/JE, nominal, tanggal, currency, kapasitas atau cakupan pencariannya belum terbukti tidak memperoleh jalur khusus referensi tersebut. Tinjau sumber dan gunakan task/hold/escalation serta alokasi manual/grup sesuai kebijakan setelah bukti tersedia.

Satu request yang dikirim ulang mengembalikan draft yang sama. Form lama, source/snapshot berubah, izin dicabut atau hold akan ditolak. Muat ulang bukti dan status sebelum mencoba kembali. Reviewer membuka hold secara eksplisit; pencarian ulang tidak membatalkannya. Draft/approval FAROS tidak membuat dokumen bisnis SAP dan tidak menetapkan pelunasan AR/AP yang belum terbukti.

## Dashboard dan jadwal rekening koran

Monitoring membedakan matched, workflow, approval, tugas dan cakupan dokumen. Bila jadwal kewajiban rekening belum lengkap, jumlah expected/received/missing/pending/invalid ditampilkan sebagai **— / Jadwal rekening belum lengkap**, bukan nol.

Admin perusahaan mengatur frekuensi, tanggal efektif, hari wajib, grace dan tenggat melalui **Atur kewajiban statement rekening ini** pada Matching. Kemampuan mengunggah harian maupun bulanan tidak otomatis menetapkan kewajiban setiap rekening. Cakupan parsial terlihat pada matriks rekening; approval dan matching tetap terpisah dari cakupan.

Monitoring memakai hasil terverifikasi dengan waktu pemeriksaan yang ditampilkan. Data tugas dan bukti keputusan diperiksa kembali. Layar yang baru pertama dibangun pada cakupan besar dapat lebih lambat; angka benchmark dan batas terakhir ada di [laporan](vpn-continuation-delivery.md).

## SAP Sync dan bukti historis

Buka **Koneksi SAP & Sync → Sync Periode**. Lima kelompok semula tetap dipilih secara default. **Down Payments** dan **Deposits** merupakan pilihan tambahan. Ketika dipilih, data masuk ke snapshot terenkripsi dalam source yang sama. Objek kosong tetap kosong. Hasil complete berarti ekstraksi sesuai window selesai, bukan semua saldo historis telah terverifikasi.

Snapshot Oktober dan September–November belum memuat seluruh sejarah sejak2020. AR/AP dapat tetap `needs_evidence`, termasuk uang muka yang ditarik, kredit, cancellation/reversal atau internal reconciliation yang belum lengkap. Angka `$count` jurnal dari API terbukti berbeda dengan record GET; angka itu tidak dipakai sebagai opening balance atau bukti kelengkapan.

Working Capital tetap memisahkan Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast dan Funding Holding. Budget, rencana dan draft funding tidak menjadi kas aktual; saldo cut-off yang belum terbukti tetap unknown.

## Gmail dan scanner

Status: **menunggu konfigurasi**, sesuai jawaban pengguna "Catat menunggu konfigurasi". Belum ada mailbox tersambung. Admin perlu menyediakan konfigurasi OAuth aplikasi Google pada server, mendaftarkan mailbox/sender sesuai rekening dan menyelesaikan consent melalui akun Google yang benar. Rahasia OAuth dimasukkan pada konfigurasi privat, bukan chat, source repository atau laporan. Setelah terhubung, jalankan fetch manual dan verifikasi scan → parse → review/approval.

ClamAV nyata sudah memindai fixture PDF/XLSX/CSV bersih dan menolak timeout. OCR Windows nyata juga diuji. EICAR masih terhalang antivirus host; tidak ada pengecualian atau penonaktifan antivirus. Scanner yang tidak siap tetap mengarantina dokumen.

## Operasi dan bukti

Web 8871 dan worker intake/parsing dipertahankan. Worker rekonsiliasi dimuat ulang melalui scoped cooperative stop (menunggu pekerjaan berjalan selesai), lalu dihidupkan kembali dengan kode akhir. Identitas worker: `faros-app/storage/app/private/runtime/v2-worker-owner.json`. Worker SAP diperbarui secara khusus dengan pause/resume antrean SAP setelah proses/database dan ketiadaan job aktif dibuktikan. Identitas worker baru: `faros-app/storage/app/private/runtime/v2-sap-worker-owner.json`. Memori worker SAP tetap512 MiB, timeout600 detik, retry_after900 detik. Lifecycle supervisor Production belum disertifikasi.

Perintah diagnostik dari root proyek:

```powershell
php scripts/faros-v2-vpn-matching.php --report-only
php scripts/faros-v2-vpn-candidate-summary.php
php scripts/faros-v2-vpn-final-check.php
php scripts/faros-v2-vpn-final-check.php --testing
```

`--report-only` membaca run yang sudah selesai. Pencarian baru secara CLI memerlukan flag eksplisit `--run`; GUI tetap jalur normal operator. Script sync membuat snapshot baru melalui layanan dan audit existing, sehingga tidak diulang hanya untuk melihat status. Jangan menjalankan benchmark bersamaan dengan perubahan source atau tes yang memutasi database Testing yang sama.

Untuk meregenerasi handover saat seluruh bukti sudah tersedia:

```powershell
python scripts/faros-v2-vpn-delivery.py
```

Generator dan manifest B1–B8 terdahulu merupakan bukti historis. Canonical business UAT JSON/Markdown tetap utuh; tes teknis dan screenshot sintetis tidak mengubah status UAT bisnis. Baca [scope/rollback](vpn-continuation-plan.md), [ERD/dictionary](vpn-continuation-data-model.md), [laporan](vpn-continuation-delivery.md) dan handover terbaru sebelum melanjutkan.

Rollback mempertahankan snapshot, audit, kasus, reservasi dan alokasi. Nonaktifkan fitur terkait atau pulihkan hanya berkas yang hash-nya cocok dengan perubahan milik task. Pertahankan index additive; pulihkan query hint terlebih dahulu bila index akan dihapus. Source histories dan kapasitas hanya diubah melalui workflow yang sah.
