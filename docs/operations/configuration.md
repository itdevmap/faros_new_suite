# Konfigurasi environment

| Lingkungan | Kondisi implementasi saat diperiksa |
|---|---|
| Runtime operasional | Launcher Windows memuat `faros-app/.env` dan menerapkan `APP_ENV=production`. Partisi operasional di `config/faros.php` adalah `Production` |
| QA engineering | PHPUnit hanya memakai environment `testing` dan schema loopback terdaftar pada guard. Runner memilih konfigurasi privat QA sesuai kebutuhan |
| Histori | Data partisi, tanda tangan dan migrasi terdahulu tetap dapat memiliki label lama. Dokumen arsip dapat menyebut mode browser, port, atau schema legacy |
| Deployment aktual | Host, vhost, akun, sumber provider dan pemindahan data existing **NOT VERIFIED** melalui pekerjaan dokumentasi ini |

Gunakan template environment sesuai target. Database, queue, session, cache dan storage memakai konfigurasi Laravel. Simpan APP_KEY, credential SAP dan Gmail di tempat privat. Perubahan kunci, source atau schema perlu mempertimbangkan data terenkripsi dan jejak audit existing.

Untuk SAP, tentukan endpoint, scope company serta TLS dan jalankan tes koneksi berizin sebelum sync. Gunakan `FAROS_SAP_BANK_COUNTER_CATEGORIES_JSON` bila perlu mengatur kategori GL lawan. Untuk Gmail, isi client ID/secret secara privat, samakan redirect URI dan aktifkan scheduler hanya setelah mailbox siap. Untuk file intake, siapkan executable ClamAV dan direktori signature, serta OCR pada platform yang digunakan. Gunakan [setup scanner](../../SETUP_FAROS_CLAMAV.ps1) bila sesuai.

Sumber [launcher](../../START_FAROS_APP.ps1), [template operasional](../../faros-app/.env.example), [template testing](../../faros-app/.env.testing.example), [partition](../../faros-app/config/faros.php), [Gmail](../../faros-app/config/gmail.php), [scanner](../../faros-app/config/intake.php), [OCR](../../faros-app/config/parsing.php).
