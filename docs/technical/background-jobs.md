# Antrean dan scheduler

**IMPLEMENTED** pada source. Proses, heartbeat dan tick aktual diperiksa di deployment.

| Worker | Pekerjaan |
|---|---|
| `faros:intake:work` | Queue intake, parsing dan email untuk scan, dokumen dan fetch Gmail |
| `faros:sap:work` | Queue SAP untuk sync, GL opening dan discovery CoA |
| `faros:reconciliation:work` | Queue matching dan batch untuk analisis, matching, proyeksi dan finalisasi sesuai guard |

Recovery SAP, intake dan parsing terdaftar setiap lima menit. Pemeriksaan enqueue Gmail terdaftar tiap menit ketika sync diaktifkan. Enqueue per mailbox tetap mematuhi readiness, interval dan scope. Matching dapat dipicu oleh publikasi evidence atau tindakan manual. Jadwal polling SAP transaksi mandiri tidak ditemukan.

Worker memakai lock, heartbeat dan kebijakan timeout/retry. Sesuaikan `retry_after` database agar melebihi timeout worker. Proses scheduler harus menunjuk runtime dan database yang sama dengan worker.

Sumber [console](../../faros-app/routes/console.php), [intake](../../faros-app/routes/intake-runtime.php), [SAP](../../faros-app/routes/sap-runtime.php), [rekonsiliasi](../../faros-app/routes/reconciliation-runtime.php), [queue](../../faros-app/config/queue.php).
