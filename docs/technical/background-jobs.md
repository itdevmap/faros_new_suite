# Antrean dan scheduler

**IMPLEMENTED** pada source. Proses, heartbeat dan tick aktual diperiksa di deployment.

| Worker | Pekerjaan |
|---|---|
| `faros:intake:work` | Queue intake, parsing dan email untuk scan, dokumen dan fetch Gmail |
| `faros:sap:work` | Queue SAP untuk sync, GL opening dan discovery CoA |
| `faros:reconciliation:work --matching-only` | Worker khusus antrean `v2.matching_queue`, terpisah dari analisis AR/AP dan batch approval |
| `faros:reconciliation:work` | Queue matching dan batch untuk analisis, matching, proyeksi dan finalisasi sesuai guard |

Recovery SAP, intake dan parsing terdaftar setiap lima menit. Pemeriksaan enqueue Gmail terdaftar tiap menit ketika sync diaktifkan. Enqueue per mailbox tetap mematuhi readiness, interval dan scope. Matching dapat dipicu oleh publikasi evidence atau tindakan manual. Jadwal polling SAP transaksi mandiri tidak ditemukan.

Worker memakai lock, heartbeat dan kebijakan timeout/retry. Sesuaikan `retry_after` database agar melebihi timeout worker. Proses scheduler harus menunjuk runtime dan database yang sama dengan worker.

`faros:queue:ensure matching --env=production` mengaktifkan penjaga matching dengan lock dan heartbeat sendiri. Launcher aplikasi menjalankannya; polling status matching yang sudah terotorisasi juga dapat mengaktifkannya untuk run yang masih mengantre. Penjaga tetap siaga saat antrean kosong dan memulai worker hanya ketika ada pekerjaan siap. Worker didaur ulang setelah satu job agar kode/configuration diperbarui pada job berikutnya. `faros:reconciliation:health` menyertakan `matching_worker` dan `matching_supervisor`. Berhenti kooperatif khusus worker ini: `faros:reconciliation:stop --matching-only --env=production`. Penghentian yang masih berjalan tetap dihormati oleh launcher. Tidak ada dispatch ulang atau reset histori melalui perintah ensure.

Sumber [console](../../faros-app/routes/console.php), [intake](../../faros-app/routes/intake-runtime.php), [SAP](../../faros-app/routes/sap-runtime.php), [rekonsiliasi](../../faros-app/routes/reconciliation-runtime.php), [queue](../../faros-app/config/queue.php).

Pada Windows, launcher SAP/intake (juga digunakan supervisor terkelola) menggunakan `WindowsDetachedProcess` dengan ShellExecute tersembunyi sebelum menjalankan script peluncuran existing. Ini memutus pewarisan handle listener HTTP: worker tidak menahan port web setelah server dihentikan. Redirect log privat, environment, queue dan lease tetap mengikuti launcher existing. Wrapper hanya menunggu launcher singkat, bukan job finansial. Tes socket Windows dan hasil pemulihan tercatat di [audit workspace](../reviews/workspace-one-second-2026-12-22.md).

Untuk mendaur ulang proses, periksa identitas run/job, status completed dan reservasi aktif, lalu gunakan stop kooperatif yang sesuai. Jangan menyimpulkan pekerjaan macet hanya dari reserved_at yang berubah: lease memang diperbarui ketika job bekerja. Jangan kill semua PHP, menghapus job, atau memakai queue:retry all untuk pemulihan tampilan.
