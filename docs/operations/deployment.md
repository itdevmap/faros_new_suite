# Deployment dan pemeliharaan

Launcher root memenuhi penggunaan lokal pada loopback. Untuk hosting tetap, gunakan web server yang didukung dengan document root `faros-app/public`, HTTPS, storage privat, akses user proses minimum dan pengamanan MySQL. Siapkan konfigurasi worker dan scheduler terkelola pada environment/database yang benar.

| Waktu | Pemeriksaan |
|---|---|
| Sebelum rilis | Back up database, storage privat, kunci dan definisi/definer trigger secara aman. Buktikan restore pada salinan terisolasi. Tinjau dependency dan migrasi yang relevan |
| Saat rilis | Terapkan migrasi dengan akun yang sesuai. Periksa route, Blade, source context, permission, akses file, scanner, worker, schedule dan smoke test pada target berizin |
| Setelah rilis | Pantau log tersanitasi, failed jobs, heartbeat, audit chain, inbox dan sync. Simpan evidence hasil verifikasi |
| Saat rollback | Gunakan perubahan yang dimiliki dan prosedur teruji. Pertahankan histori approved dan audit. Hindari penghapusan evidence atau reset data |

Gunakan [konfigurasi](configuration.md), [background jobs](../technical/background-jobs.md), [keamanan](../technical/security.md) dan [troubleshooting](troubleshooting.md).

Saat menyalin database dengan nama berbeda, sertakan dokumen privat pada disk `statements`: `storage/app/private/bank-documents/<DB_DATABASE>/`. Nama folder mengikuti database tujuan, sedangkan path relatif setiap import tetap sama. Menyalin SQL saja tidak membawa rekening koran. Verifikasi checksum file terhadap import dan bukti scan aslinya, pertahankan kunci yang diperlukan, dan pastikan berkas dapat dibaca proses web serta worker. Jangan mengaktifkan fallback otomatis ke storage database lain.
