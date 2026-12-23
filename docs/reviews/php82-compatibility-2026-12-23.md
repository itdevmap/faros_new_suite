# Audit kelayakan PHP 8.2

Status: **porting memungkinkan; konfigurasi/dependensi existing belum kompatibel**. Audit 23 Desember 2026 hanya membaca source, metadata Composer dan dokumentasi upstream serta menjalankan lint. Tidak mengubah Composer manifest/lock/vendor, PHP runtime, worker, database atau konfigurasi operasional. Perubahan `php: ^8.2` yang sudah ada pada composer.json dipertahankan.

## Kondisi yang diperiksa

| Komponen | Existing | Implikasi |
|---|---|---|
| composer.json | PHP ^8.2, Laravel ^13.0 | Batas PHP root belum cukup untuk menurunkan kebutuhan framework |
| composer.lock platform | PHP ^8.3 | Manifest dan lock tidak sinkron; Composer validate melaporkannya |
| Laravel | 13.42.0, PHP ^8.3 | Target PHP 8.2 memerlukan framework yang kompatibel, misalnya Laravel 12 |
| Komponen Symfony | 8.1.x, PHP >=8.4.1 | Perlu di-resolve ulang, dengan Symfony 7.4 sebagai target kompatibel PHP 8.2 |
| PHPUnit | 12.5.44, PHP >=8.3 | PHPUnit 11.5 mendukung PHP 8.2 |
| Pint | 1.32.3, PHP ^8.3 | Resolver perlu memilih versi kompatibel PHP 8.2 |
| Launcher | minimal PHP 64-bit 8.4.1 | Guard/pemilihan runtime perlu disesuaikan setelah lock kompatibel |

`composer prohibits php 8.2.35 --locked --no-plugins --no-scripts` mengonfirmasi paket penghambat tersebut beserta dependensi pengujiannya. Command dijalankan menggunakan PHP 8.2.35 dengan jaringan Composer dinonaktifkan; tidak melakukan install/update. Composer validate menyatakan JSON valid tetapi lock sudah tidak sinkron.

## Pemeriksaan source

700 file PHP pada app, bootstrap, config, routes, database dan tests diperiksa dengan `php-8.2.35 -n -l`: **0 kegagalan sintaks**. Ini bukan pengujian bootstrap, API framework atau alur bisnis.

- User.php memakai atribut Eloquent Fillable dan Hidden. Source upstream Laravel 12 tidak mempunyai kedua class tersebut: porting harus memakai properti model yang kompatibel, termasuk menjaga password/remember_token/NIK tetap tersembunyi dari serialisasi.
- AuthenticationTest memakai PreventRequestForgery dari Laravel 13. Laravel 12 mempunyai ValidateCsrfToken/VerifyCsrfToken; pengujian CSRF perlu disesuaikan tanpa menghilangkan proteksi.
- Ada 17 referensi Dom HTMLDocument pada 12 file tes. API native ini memerlukan PHP 8.4. Pengujian DOM perlu memakai alternatif yang tersedia di PHP 8.2.
- InvoiceWorkspaceSearch memakai array_all. Polyfill PHP 8.4 yang terpasang sekarang menyediakannya; pastikan autoload polyfill masih ada pada graph dependensi baru atau ganti pemanggilan dengan kode setara.
- Guard scripts/find-faros-php.ps1, setup dan dokumentasi instalasi masih mengikuti runtime/dependensi saat ini. Vendor platform_check.php menolak PHP di bawah 8.4.1; file generated ini harus dibangkitkan Composer dari lock baru, bukan diedit manual.

## Jalur implementasi yang perlu diverifikasi

1. Siapkan checkout/salinan terisolasi dan manifest target Laravel 12, PHPUnit 11.5 serta platform PHP 8.2.35.
2. Resolve dependensi lengkap pada target tersebut; Laravel 12 juga membatasi versi paket transitif lain. Jangan menganggap lock lama dapat dipakai hanya dengan mengganti angka PHP.
3. Sesuaikan API/model/tes/launcher di atas dan pertahankan privacy, CSRF serta guard finansial existing.
4. Uji bootstrap, login, permission, upload/parser, queue, matching Bank, AR/AP, laporan dan migrasi pada schema QA terisolasi menggunakan PHP 8.2.
5. Validasi lock/platform, lalu rencanakan perpindahan runtime operasional setelah regresi lulus. Belum ada klaim aplikasi berjalan di PHP 8.2 atau perubahan versi yang diterapkan.

Dokumentasi upstream diperiksa langsung: [Laravel 12](https://laravel.com/docs/12.x/releases), [Laravel 13](https://laravel.com/docs/13.x/releases), [Symfony 7.4](https://symfony.com/releases/7.4), [PHPUnit](https://phpunit.de/supported-versions.html), [Dom HTMLDocument](https://www.php.net/manual/en/class.dom-htmldocument.php).
