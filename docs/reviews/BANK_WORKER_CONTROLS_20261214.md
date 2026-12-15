# Pemulihan proses rekonsiliasi melalui aplikasi

Pengguna meminta pemulihan operasional langsung dari sistem setelah insiden Maybank. Bank Matching kini menampilkan Status Proses Rekonsiliasi, Periksa Status, serta Jalankan Proses/Aktifkan Penjaga sesuai keadaan dan hak pengguna. Worker yang sudah aktif tidak dimulai ulang. Tidak ada perubahan matching/approval/source engine atau startup Windows.

Scope/ownership/acceptance/rollback sebelum coding: `docs/evidence/bank-worker-controls/2026-12-14/scope.md`. Delapan file runtime:

- `faros-app/app/Services/Reconciliation/ReconciliationWorkerControl.php` (baru)
- `faros-app/app/Http/Controllers/ReconciliationWorkerController.php` (baru)
- `faros-app/routes/web.php` (dua route)
- `faros-app/resources/views/workspace/pages/bank-worker.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/bank-workbench.blade.php` (satu include)
- `faros-app/public/js/bank-worker.js` (baru)
- `faros-app/public/js/operations-v3.js` (import/mount)
- `faros-app/public/css/bank-workbench.css` (aturan panel terisolasi)

Tidak ada migrasi/relasi baru, role/grant, SAP business write, posting atau bypass finansial. Workbench logic asli terverifikasi identik dengan preimage; engine/job/supervisor/launcher tidak diubah. Dirty work terkait statement upload, audit multi-bank, AR/AP, source dan histori dari tugas lain dipertahankan. Fase bisnis/canonical UAT tidak berubah.

Pengujian final: 16 kasus baru / 133 assertions PASS dan 4 kasus original SmartBankMatchingV2 / 35 assertions PASS, total 20 kasus unik / 168 assertions. Mencakup operator berwenang, reader, admin konfigurasi tanpa hak finance, guest/inactive/revoked, service permission, cross-source/environment, CSRF/revisi, parameter proses terlarang, no GET launch, no runtime detail leak, healthy/stale/busy locks, stop kooperatif, start lease, concurrent mutex, sanitized launch failure, adoption supervisor dan throttling. Tes original memeriksa render Bank/Command Center, hold, double reservation serta actor revoked. Scope tidak diperluas ke modul tidak terkait.

60 pemeriksaan native Chromium PASS pada komponen Blade/CSS/modul aktual: 1440/390px, status aktual dan fixture presentasi stopped/readonly/locked, tombol/overflow/label, single POST pada klik ganda, starting tidak dianggap running, GET observation, kegagalan dan periksa ulang, revisi sumber berubah, lock disabled dan respons halaman lama. Seluruh fetch worker diintersep sebelum modul UI asli diimpor; tidak menyalakan worker asli dari fixture. Render aktual read-only memakai rekening Maybank PMI Production-labelled; controller aktual juga diuji status 200/running dan POST idempotent 200/running dengan audit skipped tanpa restart. Bukti teknis ini bukan logged-in business UAT atau SAP live. Screenshot desktop/mobile aktual dan stopped tersimpan; screenshot stopped adalah fixture presentasi, bukan penghentian worker Production.

Provenance awal: suite pertama 15 kasus / 132 assertions memiliki dua kegagalan fixture, bukan pass. Setup fixture memiliki synthetic SAP calls sebelum pengukuran no-HTTP; HTTP client direset setelah setup. Delapan input terlarang awal dikirim terpisah sehingga permintaan ketujuh dibatasi throttle; final menguji semua field dalam satu permintaan dan menambah tes throttle terpisah. Final suite 16/133 sepenuhnya pass. Penambahan padding/button scoped CSS diverifikasi ulang dengan 60 checks; bukti awal tidak dianggap hasil final.

Batas: tombol memulihkan worker yang berhenti atau penjaga yang hilang. Lock aktif/usang, penghentian kooperatif yang masih berjalan dan konfigurasi tidak valid membutuhkan pemeriksaan, bukan force-restart. Proses aktif tidak berarti seluruh antrean selesai. Pekerjaan otomatis berwenang yang sudah mengantre dapat melanjutkan finansial sesuai actor/policy asli; tidak ada keputusan approval pada endpoint worker. Aplikasi web harus dapat diakses untuk memakai tombol; OS autostart tidak dipasang oleh tugas ini.

Panduan [pemulihan proses](../guides/RECONCILIATION_WORKER_RECOVERY.md), [arsitektur dan kamus API](../architecture/RECONCILIATION_WORKER_CONTROL.md). Audit requested/observed/skipped/failed canonical tersedia; engineering delivery mengikat SHA manifest pada `delivery-audit.json`. Evidence lengkap/manifest/preimages/contextual reverse patch di folder task. Rollback hanya owned hunks/new files setelah memeriksa hash terbaru; preserve source, finance, audit, jobs, worker sehat dan dirty work lain. Tidak ada persetujuan implementasi ulang yang tertunda untuk permintaan maintenance yang sudah diberikan.
