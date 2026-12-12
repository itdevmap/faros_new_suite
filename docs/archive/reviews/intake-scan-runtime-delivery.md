> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# File quarantine & antivirus runtime — hasil 17 November 2026

Status: **implemented/tested, ready for review, EICAR host limitation disclosed**. Scope aktif hanya perbaikan scan ini. Tidak membuka fase/modul baru atau Production. Basis scope/rollback: [execution plan](intake-scan-runtime-plan.md); [state/ERD/dictionary/audit](intake-scan-runtime-architecture.md); [Windows/runtime manual](../guides/windows-intake-runtime.md).

## Root cause dan hasil

Sebelumnya upload sudah menyimpan original privat dan mengirim ScanStatement ke database queue `intake`, tetapi tidak ada queue worker dan FAROS_CLAMSCAN_BINARY belum dikonfigurasi. START_FAROS_APP hanya menjalankan web. Parser memakai queue lain, `parsing`; menjalankan worker default atau intake saja tidak cukup untuk handoff sampai parsing.

Sekarang official ClamAV Windows x64 1.5.4 terpasang portable, archive SHA256 diverifikasi terhadap metadata resmi Cisco-Talos dan FreshClam memverifikasi database resmi. Versi signature 28186, main 63, bytecode 339 pada verifikasi. Bukan simulasi scanner. Startup mengecek readiness dan menjalankan worker singleton database `intake,parsing`. Worker heartbeat dan cooperative stop tersedia; kedua script PowerShell parsed dengan 0 syntax error. Pemanggilan startup ulang tidak menambah worker.

Upload lokal pengguna prefix **1cf8ae3b**, environment data Testing: hasil nyata **ready / clean**, timestamp awal/akhir ada, scan_checksum sama dengan original checksum, original privat tetap ada, audit valid. Parser otomatis telah dijalankan tetapi menghasilkan **PARSER_MAPPING_REQUIRED**. Ini permintaan mapping kolom yang harus diselesaikan operator melalui Spreadsheet Mapping, bukan kegagalan antivirus. Tidak ada angka/file bank pribadi yang disalin ke evidence publik.

Web pengguna port 8871 dipertahankan. Worker lokal aktif dan health scanner ready pada akhir verifikasi; local queue sudah kosong. [Snapshot runtime](../../evidence/intake-scan-runtime/2026-11-17/runtime-local.json), [health akhir](../../evidence/intake-scan-runtime/2026-11-17/health-local-final.json), [startup ulang](../../evidence/intake-scan-runtime/2026-11-17/startup-repeated.txt). Ini proses lokal yang harus dijalankan lagi setelah reboot; bukan Windows service otomatis. Background supervisor saat pengerjaan tidak mengubah startup Windows.

## Perubahan dan batas

Enam state publik: PENDING_SCAN, SCANNING, CLEAN, INFECTED, SCAN_FAILED, SCANNER_UNAVAILABLE. Penyimpanan blocked/pending lama tetap kompatibel. Scan exit 0 saja memberi clean, dengan permission, format/checksum, current attempt UUID dan signed audit. Missing scanner, timeout, akses gagal atau hasil terlambat tidak meloloskan karantina. Retry membutuhkan perbaikan scanner dan izin company-scoped terkini. Scan bersih meminta existing parser secara idempotent; engine OCR/reconciliation dan approval tidak diubah.

Riwayat menampilkan upload/mulai/selesai scan WIB, keamanan/antrean, pesan aman, loader indeterminate, hasil parser terpisah, private download/retry sesuai hak. Polling tetap lima detik. Admin dapat melihat safe reason code, bukan path atau stdout antivirus.

Migration additive 000015 hanya tiga kolom nullable scan_started_at, scan_finished_at, scan_attempt_id. Testing dahulu, kemudian local untuk kompatibilitas web pengguna; total18 migration pada kedua schema. **17 migration lama byte-identical**, tidak ada reset/drop tabel finansial, role/grant pengguna atau original upload yang dihapus. Runtime account tetap tanpa DDL. Source backup/hash dibuat sebelum coding; semua file baseline di luar 12 file ownership tetap sama. Git tidak tersedia pada sesi ini; perubahan dilacak melalui source archive + SHA256.

## Pengujian dengan batas bukti

Baseline32 tests/297 assertions PASS. Final selected **40 tests, 328 assertions, 0 failures/errors, 1 skipped**. Filter mencakup intake, HTTP parsing, approval workflow dan scanner runtime; real clean-format case tidak diulang dalam command akhir karena sudah dibuktikan oleh browser/worker nyata. [JUnit](../../evidence/intake-scan-runtime/2026-11-17/final-tests.xml), [output](../../evidence/intake-scan-runtime/2026-11-17/final-tests.txt).

| Kasus yang diminta | Hasil aktual |
|---|---|
| PDF normal | Real ClamAV clean, parser completed melalui worker database |
| XLSX normal | Real ClamAV clean, parser completed melalui worker database |
| CSV normal | Real ClamAV clean, parser completed melalui worker database |
| Scanner unavailable | Contract/HTTP: karantina, safe state, retry ditolak sebelum repair |
| Worker berhenti | Browser nyata: tiga job tersimpan, status worker berhenti, tidak ada download/parsing |
| Timeout | Symfony/ClamAV nyata timeout 1 detik fail-closed; contract job mencatat gagal dan original dipertahankan |
| EICAR resmi | Fixture68 byte dari secure.eicar.org dihapus Windows Defender (ThreatID2147519003, action success). ClamAV mengembalikan exit2 karena file hilang; tidak diberi clean. **Real ClamAV exit1 EICAR belum tervalidasi**, test ditandai skipped. Tidak ada antivirus exclusion/bypass. Contract infected tetap PASS dan tidak mengantre parser |
| Retry setelah perbaikan | Contract readiness + permission + job: gagal → pending → clean, parser hanya sekali; belum simulasi gangguan instalasi antivirus pada mesin pengguna |
| Duplicate job/worker | Database duplicate dispatch hanya satu job; in-flight attempt tidak ditimpa; duplicate clean delivery tidak menggandakan parser; worker kedua ditolak pada browser dan CLI nyata |
| Tidak ada bypass karantina | Download/parser menolak pending/infected/failed/tampered/unsigned clean; signed evidence/current permissions tetap wajib |

Real browser/queue: **16 PASS / 0 FAIL**, empat PNG desktop/mobile. Real worker memproses tiga scan dan tiga parser job, semua selesai; audit valid. Tambahan **4/4 CLI control checks PASS** (start/duplicate refusal/graceful stop/stopped health). [Browser results](../../evidence/intake-scan-runtime/2026-11-17/browser/results.json), [real worker rows](../../evidence/intake-scan-runtime/2026-11-17/browser/real-worker-results.json), [CLI controls](../../evidence/intake-scan-runtime/2026-11-17/worker-control.json).

Antrean Testing lama18 jobs dipertahankan, tidak diproses worker QA. Probe nyata menggunakan clone transport table sementara dengan driver database dan queue names yang sama, DB_QUEUE_TABLE hanya di child QA. Table QA sudah kosong dan dihapus; probe gagal awal (fixture self-grant diblokir dan router cwd salah) diperbaiki, grants/identities/company QA dinonaktifkan dan uploads/audit tetap disimpan. [Cleanup](../../evidence/intake-scan-runtime/2026-11-17/qa-cleanup.json). Initial real-ClamAV run gagal pada EICAR yang dihapus host; output awal dipertahankan sebagai bukti keterbatasan, bukan dihitung PASS. Full suite seluruh modul tidak dijalankan ulang atau diklaim lulus.

## Screenshot dan operasional

[Galeri sebelum/sesudah secara deskriptif + screenshot hasil nyata](../../evidence/intake-scan-runtime/2026-11-17/index.html). Screenshot menggunakan identitas/file synthetic Testing, tidak memakai data bank pengguna. Tampilan mint FAROS dipertahankan; viewport1672 dan390 tidak overflow body.

Untuk pengguna sekarang: **Rekening Koran → Riwayat** menunjukkan Bersih. Buka **Spreadsheet Mapping**, pilih dokumen, petakan kolom dan jalankan parsing sesuai manual existing. Jangan upload ulang hanya karena mapping diperlukan. Approval dan rekonsiliasi tetap langkah terpisah.

Untuk pemakaian berikutnya jalankan START_FAROS_APP.ps1 melalui session-only ExecutionPolicy Bypass sebagaimana manual Windows. Perbarui signature setiap hari, pantau health/log privat dan restart worker setelah deployment source/config. `php artisan faros:intake:stop --env=local` berhenti setelah job saat ini, tanpa mematikan server pengguna. EICAR exit1 nyata tetap pekerjaan validasi di lingkungan keamanan yang sesuai; jangan mengurangi proteksi komputer ini. SAP belum live-verified dan tidak ada SAP business write.

Daftar file lengkap: [changed files/ownership](intake-scan-runtime-changed-files.md). Scope berikutnya memerlukan instruksi pengguna; handover sudah diperbarui agar sesi berikut tidak mengulang investigasi scanner pending.
