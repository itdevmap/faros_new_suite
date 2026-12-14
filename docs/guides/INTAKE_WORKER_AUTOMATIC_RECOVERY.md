## Parsing berhenti meskipun worker aktif

Periksa error per dokumen. Tanggal ambigu: buka hasil dan tindakan parsing, konfirmasi urutan dari sumber, lalu Baca Otomatis kembali. Header tidak ditemukan: unduh ekspor dengan judul kolom atau sediakan layout resmi; retry saja tidak memperbaiki sumber. Validasi identitas belum lulus: cocokkan nomor rekening lengkap dengan bank; enam digit terakhir yang sama belum cukup. Parsing100/validasi92 belum memenuhi syarat submit otomatis. Restart worker tidak menyelesaikan ketiga masalah sumber ini.

# Scan dan parsing Rekening Koran

Worker **Scan & Parsing** terpisah dari worker SAP. Antivirus yang siap belum berarti antrean diproses: worker intake/parsing juga harus aktif.

Di **Rekening Koran**, panel **Scan & Parsing** menampilkan status proses. Admin dengan permission `admin.companies` dapat menekan **Aktifkan Scan & Parsing**. Penjaga otomatis ikut dijalankan. Untuk worker lama yang sudah aktif tanpa penjaga, tersedia **Aktifkan Penjaga Worker**. Pengguna lain dapat melihat status dan menghubungi Admin. Gunakan **Periksa status** untuk memuat keadaan terbaru.

Saat aktif, penjaga menjalankan satu worker antrean `intake,parsing`. Worker memiliki memori PHP minimal512MiB, recycle setelah penggunaan384MiB atau1jam, dan dijalankan kembali oleh penjaga. Keluar karena gangguan sementara dicoba ulang dengan jeda bertambah; lima kegagalan dalam10menit menghentikan percobaan dan dicatat dalam audit. Proses yang terkunci tetapi tidak merespons tidak dibunuh otomatis.

`START_FAROS_APP.ps1` sekarang memastikan penjaga intake aktif. Penjaga berjalan terpisah dari jendela peluncur. Menutup browser/jendela peluncur tidak lagi menghentikan worker intake melalui blok cleanup peluncur. Setelah komputer dimulai ulang, jalankan peluncur aplikasi seperti biasa. Tidak ada layanan/startup Windows baru yang dipasang.

Perintah pemeliharaan dari direktori `faros-app`:

```powershell
php artisan faros:intake:health --scanner-check --json --env=local
php artisan faros:intake:ensure --env=local
php artisan faros:intake:stop --env=local
```

Stop bersifat kooperatif: tunggu sampai status **Tidak aktif** sebelum mengaktifkan kembali. Jangan menghentikan proses paksa ketika scan/parsing berjalan. Saat loading **Sedang dihentikan**, penjaga tidak menjalankan ulang worker; ini berbeda dari **Pemulihan otomatis**. Tidak perlu upload ulang atau menjalankan `queue:retry all`.

Antivirus tetap wajib, definisi harus segar, dan dokumen tetap di karantina sebelum scan bersih yang diaudit. Scan bersih, parsing100%, validasi100%, review dan approval merupakan tahap berbeda. Worker tidak membuat validasi atau approval menjadi lulus.

## Hasil dokumen yang dilaporkan 12 Desember 2026

| Import | Hasil setelah antrean dipulihkan | Tindak lanjut |
|---|---|---|
| `111444e0` / BCA rekening berakhiran252525 |97 transaksi, parsing100%, validasi100%; status terakhir sudah direview, menunggu approval | Konfirmasi pengguna DD/MM/YYYY dan periode1–10Desember2026 sudah tercatat melalui mapping yang diaudit. Tidak perlu upload ulang; approver melanjutkan alur yang tersedia |
| `4a1dd181` / BCA rekening berakhiran502525 |51transaksi, parsing100%, validasi100%; status terakhir sudah direview, menunggu approval | Pengguna telah mengonfirmasi DD/MM/YYYY; bukti review terpisah terautentikasi. Approval belum diberikan |
| `4a9bb439` / Danamon rekening9 | Format terbaca24transaksi, parsing100%, validasi92% | CSV memakai nomor12digit; master10digit hanya berbeda dua nol di depan. Pengguna menyatakan perlu diperiksa ke bank; validasi identitas tetap ditahan |
| `48780d22` / Maybank rekening10 | Scan bersih; ekspor satu record23kolom tanpa judul belum mempunyai mapping terverifikasi | Gunakan ekspor bank dengan judul kolom atau spesifikasi layout resmi untuk menetapkan mapping; sistem tidak menebak posisi debit/kredit/saldo |

Format tabular Danamon yang dikenali mempunyai kolom metadata berulang yang lengkap, `Date`, `Posting Date`, `Value Date`, debit/kredit/saldo. Parser menggunakan **Posting Date** sebagai tanggal pembukuan, mempertahankan kolom sumber, menerima nama bulan eksplisit, dan memeriksa metadata konstan pada seluruh baris. Format lain dengan kolom ganda tetap ditahan. Identitas rekening tetap dibandingkan lengkap; nol di depan tidak dihapus diam-diam.

Lihat [laporan dan bukti](../reviews/INTAKE_WORKER_RECURRENCE_20261212.md). Hasil ini bukan approval keuangan atau konfirmasi bisnis atas format/tanggal/identitas yang belum lengkap.
