# Gmail OAuth dan Email Inbox

**IMPLEMENTED** untuk OAuth, fetch inbox dan pemrosesan attachment. Koneksi dan consent live deployment **NOT VERIFIED** pada restrukturisasi ini.

Buat koneksi mailbox sesuai company dan izin. Jalankan Authorize dan selesaikan consent Google. Callback memeriksa challenge dan scope read-only. Refresh dan pencabutan mengikuti lifecycle token terenkripsi. Redirect URI harus cocok dengan konfigurasi Google, termasuk scheme, host, port dan path.

Worker email menerapkan filter, deduplikasi, jendela awal dan cursor sesuai hasil sinkronisasi. Pesan dan attachment yang lolos ditampilkan sesuai scope. Dokumen yang diterima masuk pipeline scan dan parser [rekening koran](bank-statements.md) atau [kartu](credit-cards.md). Periksa readiness mailbox, queue, interval, dan status dokumen jika lampiran belum tampil.

Sumber [GmailController](../../faros-app/app/Http/Controllers/GmailController.php), [GmailOAuth](../../faros-app/app/Services/Gmail/GmailOAuth.php), [GmailFetch](../../faros-app/app/Services/Gmail/GmailFetch.php), [GmailMessageIntake](../../faros-app/app/Services/Gmail/GmailMessageIntake.php). Lihat [konfigurasi](../operations/configuration.md) dan [scheduler](../technical/background-jobs.md).
