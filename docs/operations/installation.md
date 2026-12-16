# Instalasi lokal FAROS

1. Siapkan MySQL 8 pada `127.0.0.1:3306`, Composer dan PHP yang memenuhi seluruh lockfile. Gunakan PHP 64-bit versi 8.4.1 atau lebih baru yang kompatibel dengan lockfile, dengan BCMath, ZIP, cURL dan PDO MySQL. Installer MySQL juga membutuhkan MySQLi.
2. Dari `faros-app`, jalankan `composer install`. Aset Blade/CSS/JS disajikan langsung. Proses build Node terpisah tidak diperlukan untuk aset FAROS saat ini.
3. Siapkan file environment privat dari template [operasional](../../faros-app/.env.example) atau [Testing](../../faros-app/.env.testing.example) sesuai tujuan. Buat APP_KEY baru hanya untuk instalasi baru. Migrasi dan konfigurasi data existing memerlukan prosedur yang sesuai target.
4. Gunakan [setup database](../../SETUP_FAROS_DB.ps1) untuk jalur yang dibutuhkan. Tinjau guard dan script migrator sebelum menjalankan pada target. Gunakan kredensial migrator terpisah. Buat pengguna berizin melalui command FAROS yang terdaftar di [console](../../faros-app/routes/console.php).
5. Pada Windows, jalankan `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1` dari root. Buka `http://127.0.0.1:8871` atau port yang dipilih lewat parameter launcher. Launcher memeriksa PHP di PATH dan runtime lokal FAROS di `%LOCALAPPDATA%/FAROS/runtime`. Gunakan executable 64-bit yang sama untuk menjalankan Artisan dan Composer langsung dari terminal.

Lihat [konfigurasi](configuration.md), [deployment](deployment.md) dan [pengujian terisolasi](../development/testing.md). Source [launcher](../../START_FAROS_APP.ps1), [manifest](../../faros-app/composer.json), [lockfile](../../faros-app/composer.lock).
