# 03 — Queue worker audit

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Worker database existing tetap satu SAP dan satu rekonsiliasi. Antrean `sap` dan `bank_matching,reconciliation_batches`; retry_after900s tidak dinaikkan. Existing display job timeout480s/tries1/unique900s/build lock600s. Worker process512MiB, recycle384MiB/3600s, nominal worker timeout600s. Intake supervisor existing dipertahankan.

Penjaga detached memakai exclusive lock per runtime/database/kind; menunggu worker existing, restart setelah recycle/crash, bounded backoff dan circuit5failures/600s; stop kooperatif. Aktivitas DB/SAP memperbarui reservation setiap minimal15s lewat koneksi independen transaksi finance, dengan compare id+old reserved_at+attempt. Owner lama tidak boleh ack/release reservation penerus. Queued/fresh SAP delivery dilindungi dari stale-recovery. Actual browser worker mengonsumsi job, gagal saat izin dicabut dan sukses setelah retry hanya UUID fixture miliknya. Native child recycle/crash/circuit/duplicate-lock tests dan idle local cooperative reload PASS.

Windows tanpa PCNTL belum memiliki preemptive hard timeout. Normal SAP sync panjang menggunakan renewed activity lease dan bounded transport/page/record/spool existing; tidak ditambahkan durable resume checkpoint. Tidak memasang boot service/menjalankan reboot/scheduler test. Startup FAROS memastikan penjaga saat aplikasi dijalankan; deployment owner tetap harus menguji boot service dan timeout target OS. Tidak retry-all, membuang failed jobs historis atau membunuh worker aktif.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Evidence runtime: runtime-154559.json; code: config/queue.php,routes/{reconciliation,sap,intake}-runtime.php,app/Jobs,START_FAROS_APP.ps1,IntakeWorkerSupervisor. Audit tidak dispatch/retry/start/stop worker.

| Komponen | Aktual / kontrak kode | Penilaian |
|---|---|---|
| Backend | database, jobs, retry_after900s; failed database-uuids | Koneksi berhasil; Redis/Horizon tidak dipakai |
| Rekonsiliasi | PID3384 aktif/idle, bank_matching,reconciliation_batches; worker timeout600/memory384/sleep2/tries1 | Tidak backlog saat observasi; runtime process512M |
| SAP | PID6412 aktif/idle, queue sap; timeout600/memory384/sleep2/tries1; process512M | Tidak backlog; PCNTL tidak tersedia |
| Intake | PID21940 aktif, supervisor19228; intake,parsing;512Mprocess/384Mrecycle/1hmax-time | Supervisor detached/exclusive/backoff sudah ada; jangan duplikasi |
| Queue |0pending,0reserved,0active sync runs | Dispatch baru tidak diuji; queue kosong bukan bukti throughput |
| Failed jobs |2historis: SyncSapPeriod18Nov, PrepareBankGlOpening22Nov | Dipertahankan, tidak queue:retry all; exception raw disembunyikan |
| WarmBankWorkspaceProjection | existing unique job;timeout120/tries1/uniqueFor180;buildlock90;actor/account/snapshot/cutoff/runtime/db key | Source/account rechecked saat handle; key belum eksplisit processing/source/code revision |
| PrepareBankGlOpening | unique snapshot+run;timeout580/tries100/uniqueFor14400;request/execution locks;checkpoint/release2s | Slice/resume existing dipertahankan; jangan buat engine baru |
| Matching/AR/AP/batch/sync | mayoritas timeout600/tries1 | Deklarasi600<900 memberi margin300s hanya bila deadline benar-benar berlaku |

## Risiko terbukti dari kode, belum direproduksi dengan gangguan

1. Worker Laravel mengandalkan pcntl untuk alarm timeout. Host Windows tidak memilikinya. Sync histori1101/1696s melampaui600dan900; tidak boleh menyebut batas ini efektif hanya karena command berisi --timeout.
2. SAP/reconciliation memakai queue memory recycle384M tetapi tidak memiliki supervisor restart seperti intake. START_FAROS_APP memulai worker; pada finally reconciliation dapat Stop-Process terhadap worker milik launcher. Jangan menutup launcher sebagai cara stop saat job aktif. Belum ada crash/reboot test Phase A.
3. Tidak terlihat schedule:run/work aktif. Scheduled Tasks diperiksa pada host.json; keberadaan definisi Schedule bukan bukti scheduler berjalan. Jangan menjalankan recovery terjadwal terhadap pekerjaan aktif tanpa memastikan heartbeat/reservation/source/run lock.
4. Unique lease/display build lock harus menutupi eksekusi aktual dan diperbarui secara owner-bound; Windows deadline dan source-revision changes perlu negatif concurrency test. Tidak ada duplicate allocation yang diamati atau dibuat audit ini.

## Panduan operator sekarang

Periksa SAP > status Worker dan Riwayat; status aktif harus berdasarkan lock/heartbeat, bukan keberhasilan dispatch. Rekening Koran memiliki status supervisor intake. Health CLI tersedia bagi operator, bukan perintah yang dimasukkan ke form web. Pending tidak berarti completed; failed job harus diperiksa per UUID/run/scope sebelum retry terotorisasi. Jangan menghentikan job, menghapus antrean, force-unlock atau menaikkan worker count untuk diagnosis ini.

Phase B diusulkan: cooperative lifecycle/restart bounded untuk worker yang belum diawasi, startup service sesuai OS dengan approval environment, deadline/checkpoint actual, scoped recovery dan observability. Jangan mengubah konfigurasi server pada Phase A.

Update observasi15:54UTC: reconciliation aktif/busy dengan job275 WarmBankWorkspaceProjection reserved/attempt1; awalnya0jobs pada15:45UTC. Ini bukan bukti backlog berkepanjangan atau hang. Tidak didispatch helper audit baru dan tidak disentuh task ini. SAP/intake healthy dan failed count2tetap. Scheduler inventory:0schedule process teramati, ScheduledTasks dapat diakses tetapi tidak menemukan action yang cocok FAROS/artisan schedule; schedule:list hanya menunjukkan empat definisi, bukan execution history. Tidak mengasumsikan semua mekanisme boot/service lain sudah dikesampingkan.
