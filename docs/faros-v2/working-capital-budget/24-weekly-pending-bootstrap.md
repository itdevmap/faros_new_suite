# Budget Mingguan: halaman persiapan tidak mulai polling

18 Desember 2026. Koreksi lanjutan keluhan pengguna "masih muter-muter"; tidak membuka fase baru. Scope/acceptance/ownership/rollback ditulis sebelum coding di `docs/evidence/weekly-pending-bootstrap/2026-12-18/scope.json`. Semua perubahan KMK/Closing/cache sebelumnya dipertahankan.

## Penyebab yang direproduksi

`weekly/pending.blade.php` tidak menyediakan `data-v3-sidebar-toggle`, berbeda dari halaman budget lengkap. `v3-shell.js::sync()` menganggap elemen itu selalu ada, lalu memanggil `trigger.setAttribute(...)` pada NULL. `control-v3.js` memanggil mountShell sebelum memasang modul operasi; exception tersebut menghentikan inisialisasi sebelum `mountWeeklyBudget` memasang pemeriksaan status.

Akibatnya worker dapat menyelesaikan data, tetapi browser tetap menampilkan progress tanpa pernah mengirim GET status. Ini berbeda dari cache lambat. Pengujian sebelumnya langsung memasang modul weekly pada HTML yang sudah siap dan tidak menguji seluruh bootstrap premium/control/operations di halaman pending; karena itu kegagalan ini terlewat. Koreksi performa/cache sebelumnya tetap berguna, tetapi tidak menyelesaikan exception UI ini.

Browser regression mereproduksi preimage-equivalent halaman tanpa toggle dan **exact preimage v3-shell.js**: TypeError `Cannot read properties of null (reading 'setAttribute')`, **0 polling requests**. Rekaman diagnosis awal, before screenshot dan browser.json tersimpan dalam folder evidence. Ini reproduksi teknis terkontrol, bukan klaim inspeksi sesi browser pribadi pengguna.

## File yang diubah dan reuse

- `faros-app/resources/views/workspace/pages/weekly/pending.blade.php`: tambahkan tombol sidebar yang sama dengan halaman weekly lengkap, termasuk icon, label dan aria-expanded. Tidak mengubah angka, state data atau workflow.
- `faros-app/public/js/v3-shell.js`: tiga pemakaian trigger opsional memakai optional chaining (aria-expanded, focus saat close, aria-label). Kontrol yang tidak ada tidak lagi menghentikan bootstrap/polling. Perubahan shared ini diperlukan oleh loading page; sidebar yang memiliki kontrol tetap berperilaku sama.
- Baru `scripts/weekly-pending-bootstrap-runtime.php`: CLI local/loopback terikat DB yang tepat dan actor berizin, menangkap full pending Blade, termasuk bootstrap produksi; GET read-model saja. Bukti HTML pribadi disanitasi, tanpa session browser baru atau financial POST. Mendukung signed engineering completion.
- Baru `scripts/weekly-pending-bootstrap-browser.py`: native Chrome dan dedicated ephemeral loopback HTTP fixture, menyajikan HTML aktual beserta seluruh asset JavaScript/CSS aktual. Tidak memanggil mountWeekly secara manual. Respons GET status dikendalikan PREPARING -> READY; HTML setelah reload adalah actual authorized ready Blade. Financial POST ditolak. Before fixture memakai preimage shell dan missing toggle yang setara preimage template.

Tidak mengubah service perhitungan, cache key/TTL, global-source revision, auth, permission, approval, source atau SAP. Tidak ada migration, tabel, ERD atau data dictionary baru. Relasi tetap request berscope -> worker/read-model -> GET status -> browser reload -> ready view. ERD existing `docs/architecture/ERD_AND_DATA_DICTIONARY.md` tetap.

## Verifikasi terfokus

- **28 native Chrome checks PASS**. Reproduksi kegagalan sebelum perbaikan; bootstrap premium -> control -> operations -> weekly yang asli berjalan sesudahnya; desktop 1672x941 dan mobile 390x941 mengirim dua status GET lalu reload otomatis menjadi budget READY, tanpa JS boot errors dan tanpa financial POST. Sidebar dapat dibuka/ditutup.
- Fixture tanpa tombol dengan shared guard baru juga berhasil polling dan reload: melindungi halaman lain yang tidak memasang kontrol opsional. WORKER_REQUIRED menjelaskan status dan berhenti polling; transport failure menjelaskan koneksi/sesi, tidak diam-diam terhenti karena bootstrap.
- Dua focused feature tests existing: `test_prepared_workspace_worker_roundtrip_and_scope_invalidation` dan `test_global_apply_same_source_reuses_budget_and_renders_current_revision`: **2 PASS / 33 assertions**. Hak/invalidasi sumber dan current revision tetap. Tidak ada file feature test yang diubah; percobaan helper menambah assert dibatalkan karena path kerja keliru sebelum menulis apa pun. Log di `feature-tests.txt`.
- `owned.patch` reverse git apply check PASS; helper PHP syntax PASS; actual pending Blade berhasil compile/render. JavaScript diuji melalui parse/import seluruh module tree Chrome, bukan sekadar pencarian string.
- Screenshot `before-pending-1672.png`, `ready-1672-actual.png`, `ready-390-actual.png` ditinjau: progress sebelumnya tetap, setelah perbaikan budget tampil. Green Premium dipertahankan. Tidak ada klaim pixel-perfect baru, business UAT/live SAP PASS, atau SLA berdasarkan fixture status terkontrol.

Dampak langsung: semua pending Working Capital yang memakai template ini dan shared sidebar presentation. Tidak melakukan sweep financial module lain; regression menutupi shared trigger pada desktop/mobile, dengan dan tanpa kontrol. Source keamanan/data finansial tidak dimutasi. Tidak menjalankan sync SAP atau menaikkan resources.

## Panduan, audit dan rollback

Lakukan **Ctrl+F5 sekali** pada halaman yang masih terbuka agar markup dan modul sebelum perbaikan dimuat ulang. Halaman pending sekarang mulai mengecek status dan berpindah otomatis ke hasil ketika READY. Data yang belum memiliki bukti tetap nullable; kesiapan browser tidak mengesahkan saldo/approval. Tidak perlu upload atau sync ulang untuk memulihkan UI ini.

Audit persiapan display tetap existing; manifest dan `completion.json` berisi authenticated engineering audit. Tidak ada persetujuan keuangan atau phase advancement. Rollback hanya hunks `owned.patch` terhadap `preimages.zip` sesudah reverse-check dan pemeriksaan pekerjaan lain; jangan reset file keseluruhan atau menghapus bukti/cache/job.
