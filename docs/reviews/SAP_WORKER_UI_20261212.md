# Kontrol worker SAP dari FAROS — 12 Desember 2026

## Scope, ownership dan acceptance sebelum coding

Permintaan pengguna: menyediakan tampilan sistem untuk mengaktifkan worker, melanjutkan konteks antrean sinkronisasi SAP PMI. Scope aktif hanya SAP → semua tab: panel status aktual, Aktifkan Worker, Periksa Status. Worker satu instalasi/database melayani semua sumber; aktivasi memakai izin global existing sap.connection.manage, status memakai akses SAP existing. Tidak menambah kontrol worker intake/rekonsiliasi atau menghentikan worker yang sedang memproses data.

Ownership: SapRuntime.php, service baru SapWorkerControl.php/SapWorkerLauncher.php, controller baru SapWorkerController.php, routes/web.php (dua route worker), SapController.php (data panel), sap.blade.php (include), partial baru sap-worker.blade.php, sap-v3.js/css (panel/poll), tes fokus dan helper/evidence/manual task. Preserve perubahan parsing/intake/START_FAROS_APP.ps1/composer dan docs yang sudah dirty; hanya append log bersama.

Acceptance: status berhenti/memulai/aktif/tidak merespons berasal dari lock+heartbeat; admin bisa POST memulai proses hidden server-owned dengan command/arg tetap dan PHP memory512M. Tidak ada perintah/path/queue dari request. Lock startup dan lock worker per environment/database menolak launch ganda; lock stale tetap tidak boleh dibajak. Tidak ada GET startup, tamu/non-admin/revoked/CSRF bypass, kebocoran PID/path/credentials/payload atau mutasi sumber/finance/SAP bisnis. START request/outcome/rejection diaudit; kegagalan dilaporkan tanpa false success. Panel responsif mint, pending/loading, polling yang berhenti saat keluar halaman, retry manual untuk cek status. Native form tetap berfungsi tanpa JavaScript.

Dampak langsung: SAP konfigurasi/riwayat/global source, antrean sap dan snapshot/otomatisasi existing sesudah publish. Pengujian terbatas controller/service/runtime, terkait SAP configuration/Production/isolation, browser normal login desktop/mobile dan start worker Testing dengan queue kosong. Tidak memicu sinkronisasi live baru, financial approval, full sweep atau update business UAT. Periksa status/migrasi sebelum edit; baseline33 migrasi Ran (pemulihan sesi yang sama), verifikasi ulang saat delivery.

Relasi tidak berubah: sesi/RBAC → controller → audited start request → proses CLI managed → lock+heartbeat → antrean SAP → existing source validation/GET/snapshot. Tidak ada tabel, migration, ERD atau dictionary baru.

Rollback: reverse owned hunks/preimages setelah memeriksa edit terbaru. Jika worker yang dimulai task harus dihentikan, gunakan managed stop hanya untuk environment yang dimiliki setelah job selesai. Jangan hapus/reset queue/run/snapshot/audit atau hentikan worker local aktif. Hilangkan panel/routes tidak menghapus history; tidak membuka fase baru.

## Hasil dan panduan

Implementasi selesai lokal. Panel mint berada di semua tab SAP; status server, pending, Periksa Status, dan polling5detik. Aktivasi POST dengan command/arg server-owned, managed singleton lock dan launch mutex/lease20detik. Status aktif hanya setelah lock+heartbeat; proses stale yang masih memegang lock tidak diganti. Operator SAP hanya membaca status; izin global sap.connection.manage diperiksa route/controller dan service sebelum startup, dengan pemeriksaan terkunci saat audit request. Login/active-user, CSRF/origin protection framework dan throttle10/menit tetap berlaku. Tidak ada stop/kill/reset/retry global melalui UI.

Startup Windows memakai executable PHP yang benar-benar menjalankan web, hidden PowerShell Start-Process, memory512M dan log privat. Linux memakai detached nohup dengan argumen terpisah; branch Linux diperiksa secara kontrak, belum diuji live. Trusted deployment environment/queue config diteruskan ke child tanpa request headers. Identitas environment/database/queue table/retry_after di-hash dan diberikan sebagai runtime-key; command CLI menolak target berbeda sebelum memegang lock atau membaca queue. Tidak ada secret dalam argumen, respons, audit atau screenshot.

Ownership diperluas karena bukti konkret inheritance failure: routes/sap-runtime.php menambah optional runtime-key guard; tests/Unit/SapRuntimeTest.php menambah identity/refusal test. CLI startup existing tanpa key tetap kompatibel. Preimage asli kedua file diambil dari HEAD yang belum berubah pada baseline; file `sap-runtime-after-guard.php` secara eksplisit adalah snapshot setelah guard, bukan rollback baseline.

Changed runtime files (11): SapRuntime.php, SapWorkerControl.php (baru), SapWorkerLauncher.php (baru), SapWorkerController.php (baru), SapController.php, routes/web.php, routes/sap-runtime.php, sap.blade.php, sap-worker.blade.php (baru), public/js/sap-v3.js, public/css/sap-v3.css. Tests3: feature SapWorkerControlTest.php, unit SapWorkerLauncherTest.php (baru), unit SapRuntimeTest.php. Helper scripts/sap-worker-ui-browser.py, manual docs/guides/SAP_WORKER_CONTROL.md, review/evidence dan append logs. Tidak mengubah START_FAROS_APP.ps1, composer, parsing/intake atau business engine.

```mermaid
flowchart LR
  U[Admin konfigurasi SAP] --> P[POST aktivasi dan izin terkunci]
  P --> A[Audit request]
  A --> M[Startup mutex per environment/database]
  M --> C[Proses CLI hidden dan runtime-key]
  C --> V[Verifikasi target database/queue]
  V --> L[Managed lock dan heartbeat]
  L --> Q[Antrean SAP existing]
  Q --> S[Validasi sumber dan GET SAP existing]
  S --> N[Snapshot immutable existing]
  L --> H[Status panel untuk pengguna berizin]
```

## Bukti akhir

- Backend final: **38 tests / 433 assertions PASS**,19,37detik. tests-delivery.xml/txt adalah provenance akhir; tests-first berisi2gagal/13pass karena company code fixture harus uppercase dan inactive-user middleware redirect302/logout, bukan403. Fixture/ekspektasi diperbaiki tanpa melemahkan larangan. tests-final34/415 adalah checkpoint sebelum runtime-key/launcher coverage, bukan hasil tambahan yang dijumlahkan.
- Suite mencakup aktivasi admin, duplicate, native redirect, status read-only, tamu/non-admin/akses perusahaan dicabut/akun inactive/admin revoked, CSRF, request command/queue/binary/environment ditolak, config queue tidak siap, stale held lock, startup mutex/recent/expired lease, launcher failure tersanitasi/audit autentik, belum-heartbeat tetap starting, binary installed, trusted env/queue inheritance dan runtime identity refusal. Related SAP picker/Production source/scope/permission/method-policy regressions ikut suite; tidak ada full finance sweep.
- Browser final: **23/23 PASS**, normal login, real POST → managed worker Testing, duplicate mempertahankan PID, empat tab, foreign-origin tanpa token419, operator directPOST403, error cek status/retry, desktop1672x941/mobile390x844 tanpa page overflow, source/finance state tetap pada final run dan audit request/observed/skipped autentik. Semua screenshot akhir dilihat secara visual. Tiga screenshot utama di browser/, bukan business UAT.
- Browser final menggunakan tabel transport QA kosong sementara, dibuat/dihapus hanya oleh helper existing Testing guard. Worker Testing milik task dihentikan; akun/grant/source fixture dinonaktifkan dengan audit, server/browser milik task ditutup. Runtime lokal PID9296 tetap aktif, tidak direstart untuk UI ini. Source PMI nyata tidak disinkronkan ulang.
- Seluruh33migrasi existing Ran sebelum perubahan. Tidak ada migration/ERD/data dictionary/table aplikasi baru. Tabel transport QA sementara kosong di-drop setelah worker stop; tidak bagian schema aplikasi. No local Production deployment atau sertifikasi business UAT. UAT canonical tidak berubah.

## Percobaan awal dan insiden QA yang dipertahankan

1. browser-attempt1 menolak startup saat menemukan9delivery SAP Testing existing. Tidak menjalankan worker.
2. browser-attempt2 menemukan asumsi tes CSRF yang keliru: Laravel mengizinkan Sec-Fetch-Site:same-origin meskipun token tidak ada. Negative aktual diganti foreign-origin dengan cookie autentik dan tanpa token (419); aturan middleware tidak diubah. Attempt itu juga mengungkap launcher memakai PHP_BINDIR compiled C:/php yang tidak berisi PHP terpasang. Error tersanitasi dan tidak ada proses aktif. Koreksi menggunakan installed PHP_BINARY/CLI sibling.
3. browser-attempt3 mencapai pending tetapi startup gagal karena executable path sebelum koreksi; cleanup Testing berhasil.
4. browser-attempt4 berhasil memulai proses, tetapi DB_QUEUE_TABLE yang diekspor ke web tidak diwariskan oleh Symfony ke PowerShell. Worker Testing jatuh ke tabel jobs default dan mengonsumsi **9delivery QA lama** (id16,17,18,24,25,26,27,30,117; semuanya unreserved attempts0 sebelum uji). Tidak ada run queued/running saat baseline; existing SapSync.execute mengembalikan no-op untuk status terminal, dan log menunjukkan9DONE singkat. Tidak ada klaim bahwa delivery tersebut tetap utuh; tidak di-enqueue ulang atau direkonstruksi. Run/snapshot/history dipertahankan. Worker tersebut dihentikan, fixture retired, transport kosong di-drop. Pemeriksaan finance_state final pada attempt ini gagal sebagaimana seharusnya karena perubahan delivery; hasil gagal tetap diarsipkan.
5. Koreksi meneruskan effective queue table/retry serta deployment env terpercaya, menambah runtime-key guard sebelum konsumsi. Browser final23/23PASS dengan transport kosong terisolasi dan tidak ada konsumsi default queue. Tambahan unit regression menguji environment inheritance, target mismatch refusal dan executable. Ini insiden QA Testing, tidak memproses ulang PMI atau mengubah local finance.

## Audit, panduan dan batasan

Audit existing table: sap worker.start_requested/start_observed/start_skipped/start_failed berisi actor, environment aplikasi, status dan sanitized reason saja; denial memakai security access.denied. Tidak ada PID/path/credential/job payload dalam API/panel/audit. Status GET tidak memicu launch atau audit polling baru. File hashes/patch/preimages dan review menjadi engineering trail perubahan.

Panduan: [SAP_WORKER_CONTROL.md](../guides/SAP_WORKER_CONTROL.md). Pengguna refresh Ctrl+F5, buka Koneksi SAP & Sync, administrator menekan Aktifkan Worker bila Tidak aktif. Periksa Status untuk retry status, tanpa POST replay. Tidak perlu terminal atau browser tetap terbuka setelah aktif. Tidak ada supervisor OS otomatis dan tidak ada UI worker intake/rekonsiliasi pada scope ini.

PMI actual e34d9e14 yang dimulai pada pemulihan sebelumnya kemudian failed SAP_MEMORY_BUDGET setelah6763record/5objek, tanpa snapshot lengkap. Worker lokal tetap aktif; UI activation ini tidak mereset run atau menambah batas sinkronisasi. Gunakan periode lebih kecil melalui alur existing setelah pemeriksaan kebutuhan data. Tidak ada pass/live completeness claim untuk run itu.

Rollback tetap owned deltas saja, jangan menimpa perubahan lain atau menghapus audit/source/run/snapshot. Tidak ada gate fase baru; implementasi ini sudah diminta eksplisit pengguna.
