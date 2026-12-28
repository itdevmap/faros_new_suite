# Deployment dan pemeliharaan

Rilis optimasi request 24 Desember membawa migrasi indeks audit aditif. Tinjau migrasi pending, terapkan dengan akun migrator melalui `php artisan migrate --force`, lalu kompilasi Blade dengan `php artisan view:cache`. Migrasi baru menggunakan online DDL dan gagal cepat ketika metadata lock tertahan; tidak memaksa rebuild yang memblokir. Reader tetap kompatibel sebelum indeks terpasang. [Rincian rilis, hasil aktual dan rollback](../reviews/full-request-performance-2026-12-24.md). Tidak memerlukan perubahan hosting, `.env`, dependency, reset cache finansial atau pengulangan matching.

Launcher root memenuhi penggunaan lokal pada loopback. Untuk hosting tetap, gunakan web server yang didukung dengan document root `faros-app/public`, HTTPS, storage privat, akses user proses minimum dan pengamanan MySQL. Siapkan konfigurasi worker dan scheduler terkelola pada environment/database yang benar.

Deploy PHP/Blade bersama file `faros-app/public/css` dan `public/js` dari commit yang sama. Jika hosting memisahkan public_html dari source aplikasi, salin aset ke document root yang benar-benar dilayani, bukan hanya memperbarui folder public pada checkout source. Stylesheet layout V3 serta workspace AR/AP memakai URL versi isi file, sehingga perubahan CSS mendapat URL baru walaupun timestamp deployment dipertahankan. Ini tidak memperbarui isi file server yang belum ikut di-deploy. Setelah deployment template, `php artisan view:clear` cukup untuk membersihkan Blade lama; tidak perlu menghapus cache finansial atau mengulang sync untuk perbaikan CSS. Jika CDN/proxy mengabaikan query versi, invalidasi aset di lapisan itu mengikuti konfigurasi hosting.

Versi source analisis AR dihitung dari byte beberapa file PHP. Checkout yang sama bisa mempunyai byte CRLF/LF berbeda walaupun Git melaporkannya bersih. Ikuti .gitattributes saat menyiapkan release dan verifikasi profil source sebelum memindahkan hasil analisis antarmesin. Pesan AR_ANALYSIS_CODE_CHANGED berarti hasil lama tidak diterima sebagai analisis untuk versi sekarang; memperbarui CSS tidak menyelesaikannya. Jangan mengubah hash bukti/guard agar data tampil. Jalankan analisis baru melalui workflow berizin setelah source dan cakupan data server sudah konsisten. [Audit remote merging dan pemuatan aset](../evidence/asset-deployment-parity/2026-12-24/verification.md).

| Waktu | Pemeriksaan |
|---|---|
| Sebelum rilis | Back up database, storage privat, kunci dan definisi/definer trigger secara aman. Buktikan restore pada salinan terisolasi. Tinjau dependency dan migrasi yang relevan |
| Saat rilis | Terapkan migrasi dengan akun yang sesuai. Periksa route, Blade, source context, permission, akses file, scanner, worker, schedule dan smoke test pada target berizin |
| Setelah rilis | Pantau log tersanitasi, failed jobs, heartbeat, audit chain, inbox dan sync. Simpan evidence hasil verifikasi |
| Saat rollback | Gunakan perubahan yang dimiliki dan prosedur teruji. Pertahankan histori approved dan audit. Hindari penghapusan evidence atau reset data |

Gunakan [konfigurasi](configuration.md), [background jobs](../technical/background-jobs.md), [keamanan](../technical/security.md) dan [troubleshooting](troubleshooting.md).

Saat menyalin database dengan nama berbeda, sertakan dokumen privat pada disk `statements`: `storage/app/private/bank-documents/<DB_DATABASE>/`. Nama folder mengikuti database tujuan, sedangkan path relatif setiap import tetap sama. Menyalin SQL saja tidak membawa rekening koran. Verifikasi checksum file terhadap import dan bukti scan aslinya, pertahankan kunci yang diperlukan, dan pastikan berkas dapat dibaca proses web serta worker. Jangan mengaktifkan fallback otomatis ke storage database lain.

Optimasi 28 Desember menambahkan indeks ukuran payload dan indeks audit perusahaan. Terapkan migrasi rilis serta `php artisan faros:ui:warm`, pertahankan cache/storage yang masih valid, lalu reload supervisor secara kooperatif setelah job selesai. [Schema, hasil pengukuran dan rollback](../reviews/cold-read-performance-2026-12-28.md).
