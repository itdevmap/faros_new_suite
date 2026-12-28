# Antrean dan scheduler

**IMPLEMENTED** pada source. Proses, heartbeat dan tick aktual diperiksa di deployment.

| Worker | Pekerjaan |
|---|---|
| `faros:intake:work` | Queue intake, parsing dan email untuk scan, dokumen dan fetch Gmail |
| `faros:sap:work` | Queue SAP untuk sync, GL opening dan discovery CoA |
| `faros:reconciliation:work --matching-only` | Worker khusus antrean `v2.matching_queue`, terpisah dari analisis AR/AP dan batch approval |
| `faros:reconciliation:work` | Queue matching dan batch untuk analisis, matching, proyeksi dan finalisasi sesuai guard |

Dashboard Keuangan, Konsolidasi Saldo Bank, dan Temuan membaca bukti lokal/cache langsung tanpa antrean tampilan. GET halaman/status tersebut tidak memanggil ensure worker atau memulai analisis AR/AP. Job warm-up dan queue dashboard/display existing dipertahankan untuk kompatibilitas pekerjaan lama serta jalur bank lain; worker tidak menjadi prasyarat menampilkan ketiga halaman ini. Sinkronisasi, parsing, matching dan analisis AR/AP untuk menghasilkan bukti baru tetap menggunakan worker.

Recovery SAP, intake dan parsing terdaftar setiap lima menit. Pemeriksaan enqueue Gmail terdaftar tiap menit ketika sync diaktifkan. Enqueue per mailbox tetap mematuhi readiness, interval dan scope. Matching hanya dimulai melalui permintaan pengguna; publikasi evidence tidak lagi menjadwalkannya. Job publikasi matching lama dikonsumsi tanpa membuat run baru. Jadwal polling SAP transaksi mandiri tidak ditemukan.

Worker memakai lock, heartbeat dan kebijakan timeout/retry. Sesuaikan `retry_after` database agar melebihi timeout worker. Proses scheduler harus menunjuk runtime dan database yang sama dengan worker.

Kesiapan antivirus intake mengikuti `FAROS_MALWARE_SCAN_ENABLED` (default true). Pada server tanpa ClamAV, false mengizinkan startup intake/launcher dan pemrosesan file tanpa memanggil binary scanner, dengan status/audit skipped yang eksplisit. Worker SAP/matching/rekonsiliasi tetap memakai konfigurasi dan antreannya sendiri. Restart intake setelah mengubah environment; [prosedur dan health](../operations/configuration.md#server-tanpa-clamav).

`faros:queue:ensure matching --env=production` mengaktifkan penjaga matching dengan lock dan heartbeat sendiri. Launcher aplikasi menjalankannya; polling status matching yang sudah terotorisasi juga dapat mengaktifkannya untuk run yang masih mengantre. Penjaga tetap siaga saat antrean kosong dan memulai worker hanya ketika ada pekerjaan siap. Worker didaur ulang setelah satu job agar kode/configuration diperbarui pada job berikutnya. `faros:reconciliation:health` menyertakan `matching_worker` dan `matching_supervisor`. Berhenti kooperatif khusus worker ini: `faros:reconciliation:stop --matching-only --env=production`. Penghentian yang masih berjalan tetap dihormati oleh launcher. Tidak ada dispatch ulang atau reset histori melalui perintah ensure.

Sumber [console](../../faros-app/routes/console.php), [intake](../../faros-app/routes/intake-runtime.php), [SAP](../../faros-app/routes/sap-runtime.php), [rekonsiliasi](../../faros-app/routes/reconciliation-runtime.php), [queue](../../faros-app/config/queue.php).

Pada Windows, launcher SAP/intake (juga digunakan supervisor terkelola) menggunakan `WindowsDetachedProcess` dengan ShellExecute tersembunyi sebelum menjalankan script peluncuran existing. Ini memutus pewarisan handle listener HTTP: worker tidak menahan port web setelah server dihentikan. Redirect log privat, environment, queue dan lease tetap mengikuti launcher existing. Wrapper hanya menunggu launcher singkat, bukan job finansial. Tes socket Windows dan hasil pemulihan tercatat di [audit workspace](../reviews/workspace-one-second-2026-12-22.md).

Untuk mendaur ulang proses, periksa identitas run/job, status completed dan reservasi aktif, lalu gunakan stop kooperatif yang sesuai. Jangan menyimpulkan pekerjaan macet hanya dari reserved_at yang berubah: lease memang diperbarui ketika job bekerja. Jangan kill semua PHP, menghapus job, atau memakai queue:retry all untuk pemulihan tampilan.

## Kontrol proses dari halaman Sync

Panel **Worker & Scheduler** memakai izin global `admin.companies`, session aktif, CSRF dan allowlist empat kelompok serta aksi start/stop. Endpoint GET `/system/processes` hanya membaca status; POST `/system/processes/{process}/{action}` memeriksa ulang otorisasi pada service, mencatat audit sebelum side effect dan menolak command, queue, PID, path, environment atau connection dari request. Monitoring SAP existing dan kontrol sumber tetap berlaku. Tombol diperbarui dari respons server dan polling lima detik; POST yang timeout tidak diputar ulang otomatis.

Pause tersimpan sebagai `.paused` di samping path runtime existing, bersama `.stop` untuk berhenti kooperatif. Kelompok Rekonsiliasi meliputi main/matching/display/dashboard agar permintaan halaman tidak menyalakan worker turunan setelah stop. Launcher, supervisor dan entry point worker menghormati pause. Start baru membuka pause setelah proses yang masih draining selesai. Job aktif, reservasi, histori dan financial evidence tidak dihapus. Startup aplikasi mengakui intake yang sengaja dipause, termasuk ketika scanner tidak siap; health memuat paused=true dan tidak mengaku scanner siap. Untuk intake yang diaktifkan kembali, kesiapan scanner mengikuti `FAROS_MALWARE_SCAN_ENABLED`.

Scheduler terkelola memakai perintah internal `faros:scheduler:work --runtime-key=...` yang hanya dibentuk launcher dari konfigurasi server, bukan diisi browser. Pemilik tunggal memiliki lock dan heartbeat, memanggil schedule:run paling banyak sekali per menit dan menunggu tick aktif selesai saat stop. Seluruh jadwal FAROS yang sudah ada mendapat guard pause dan onOneServer menggunakan store cache database, sehingga invokasi cron yang memakai source/configuration yang sama tidak mengulang jadwal yang sama pada menit yang sama. Tick eksternal mempunyai shared lock sendiri untuk membuktikan eksekusi yang masih berjalan; CommandStarting/CommandFinished merekam metadata tanpa output perintah. Label Cron terdeteksi berlaku untuk invokasi eksternal yang masih berjalan atau terakhir teramati dalam 90 detik; bukan bukti daemon OS terus hidup.

Deploy source lengkap, pastikan cache/cache_locks serta queue existing tersedia dan gunakan environment, database, cache prefix dan private runtime storage yang sama untuk web, worker dan cron. PHP CLI yang sesuai harus tersedia; akun web perlu dapat menulis private runtime dan menjalankan launcher server. Proses child tetap tersembunyi di Windows; Linux memakai mekanisme detach existing. Jika hosting melarang subprocess atau akses file, UI melaporkan kegagalan dan konfigurasi hosting perlu diperbaiki. Panel tidak menjalankan sudo, mengubah service OS, membuka port atau mengelola aplikasi lain. Storage private harus dipertahankan pada pergantian release agar pause tidak hilang.

Untuk operator: buka Koneksi SAP & Sync, aktifkan baris yang diperlukan lalu tunggu Aktif/Siaga atau Cron terdeteksi. Saat menghentikan, tunggu Dinonaktifkan; Menyelesaikan pekerjaan berarti masih ada pemilik lock. Gunakan Periksa status setelah timeout sebelum mengulang. Jadwal maintenance/recovery/Gmail yang dijalankan tetap jadwal existing, tidak ada jadwal sync finansial baru. Jangan menjalankan scheduler dengan profil lain untuk menghindari guard/mutex. Jika cron eksternal dikelola OS, toggling di panel mengatur izin eksekusi jadwal FAROS, bukan menghentikan cron OS itu sendiri.

## Optimasi idle 28 Desember 2026

Supervisor SAP dan rekonsiliasi juga menunggu antrean siap sebelum membuat child PHP, lalu melepas child ketika antrean kosong. Perubahan berlaku setelah supervisor memuat source baru. Batas decoder/proses berat tetap aman; tidak ada pemicu matching/analisis baru. [Rincian cold read, hasil dan batasan](../reviews/cold-read-performance-2026-12-28.md).
