# Kontrol operasional worker rekonsiliasi

14 Desember 2026. Maintenance yang diminta pengguna; fase bisnis tidak berubah. Panel hanya ditambahkan pada Bank Matching dan memakai supervisor/antrean rekonsiliasi original. Tidak ada perubahan engine finansial, job, konfigurasi startup OS, role/grant, tabel atau relasi.

```mermaid
flowchart LR
    UI[Bank Matching / Status Proses] --> GET[GET bank/worker/status]
    GET --> VIEW[Global source + bank.match.view + akun/sumber aktif]
    VIEW --> STATE[Lock/heartbeat worker dan supervisor]
    UI --> POST[POST bank/worker/start]
    POST --> GUARD[CSRF + revisi sumber + throttle + bank.match.create]
    GUARD --> MUTEX[Mutex aktivasi + pemeriksaan state terkini]
    MUTEX --> AUDIT[Audit permintaan]
    AUDIT --> ENSURE[ManagedWorkerLauncher.ensure reconciliation]
    ENSURE --> ORIGINAL[Supervisor/worker/antrean original]
    ORIGINAL --> JOB[Otoritas actor/sumber/bukti/approval setiap job original]
    ENSURE --> OBSERVE[State aktual + audit observed/skipped/failed]
    OBSERVE --> UI
```

Status GET tidak meluncurkan proses. POST tidak menerima nama command, queue, executable, environment, connection, kind, PID atau force. Jalur executable, runtime environment dan dua antrean tetap berasal dari konfigurasi original. Pemanggilan terhadap sumber/perusahaan lain mengikuti global model scope dan validasi identitas sumber/account aktif; layanan juga memeriksa izin sehingga route bukan satu-satunya pengaman.

Hak existing bank.match.create dipakai untuk pemulihan operasional pada rekening yang boleh dikelola. Menyalakan worker instalasi tidak memberikan akses isi job perusahaan lain; setiap job tetap memeriksa kewenangan actor original. Respons tidak memuat PID, path, heartbeat internal, credentials, company_db atau rincian antrean global.

State stopped/unmanaged dapat diaktifkan sesuai izin. Worker sehat tidak diganti; worker aktif tanpa supervisor diadopsi melalui launcher original. Lock worker/supervisor yang masih dipegang tetapi heartbeat usang menghasilkan unresponsive, bukan force-restart. Stop kooperatif yang masih berlangsung menghasilkan stopping dan marker tetap dipertahankan. Launch lease 10 detik serta mutex UI dan mutex original mencegah duplikasi. Tidak ada kill, unlock, retry-all, penghapusan job atau perubahan status transaksi.

Audit canonical existing: `worker.reconciliation_start_requested`, `worker.reconciliation_start_observed`, `worker.reconciliation_start_skipped`, `worker.reconciliation_start_failed`; module bank, entity bank_account, actor/company dan source id terikat, status eksplisit. Konfirmasi UI memakai status lock/heartbeat aktual, bukan balasan launcher saja. Kegagalan launch disanitasi.

Kamus payload API (tidak ada kolom baru): `state`, `running`, `can_manage`, `can_start`, `label`, `message`, `checked_at` (WIB), `source_revision`. State: running/unmanaged/starting/stopping/unresponsive/unavailable/stopped. HTTP private no-store; POST throttle 6/menit. Poll terlihat maksimal 30 request/10 menit, timeout 15 detik/request; start adalah klik eksplisit, tidak diulang otomatis. Respons dari halaman/revisi sumber lama ditolak. CSRF tetap aktif dan fallback form non-JavaScript kembali ke Matching dengan rekening/snapshot/cutoff.

ERD tetap: bank_accounts -> sap_data_sources; actor/company access -> bank_accounts; jobs -> matching/workflow original; audit_events tetap signed append-only. 38 migrasi existing pada pemeriksaan; tidak ada migrasi milik perubahan ini.
