# Verifikasi login NIK — 24 Desember 2026

Catatan histori: dokumen ini mencatat aktivasi fitur sebelum pengisian NIK. Setelahnya pengguna secara eksplisit mengizinkan nomor berurutan `00001` dan seterusnya; [assignment delapan akun sudah diselesaikan](sequential-assignment.md). Keterangan menunggu data asli dan 0 NIK di bawah adalah kondisi saat verifikasi awal.

## Hasil dan panduan pengguna

Login NIK tersedia pada source dan kolom NIK sudah diterapkan pada database FAROS yang sedang terkonfigurasi. Administrator membuka **Otorisasi & Audit → Pengguna → Atur NIK**, memasukkan NIK asli, lalu menyimpan. Pengguna kemudian login dengan NIK tersebut dan password existing. NIK akun lama tidak dibuat otomatis. Akun tanpa NIK masih bisa menggunakan email pada kolom login yang sama; akun yang sudah memiliki NIK memakai NIK saja.

NIK menerima teks maksimal 64 karakter, dimulai huruf/angka dan dilanjutkan huruf, angka, titik, garis bawah, garis miring atau minus. Spasi tepi dibuang, huruf dijadikan huruf besar dan angka nol di depan dipertahankan. Tidak ditetapkan panjang tetap 16 digit. NIK duplikat ditolak. UI pembuatan akun meminta NIK; service mempertahankan kompatibilitas pemanggil lama tanpa NIK selama transisi.

## Cakupan source

- `LoginRequest`: identitas NIK, normalisasi, transisi email hanya untuk akun tanpa NIK dan kompatibilitas cached form email. Autentikasi password Laravel, akun aktif, throttle dan audit tetap digunakan.
- `UserNik`: format dan normalisasi identitas, assignment berizin dan audit tanpa nilai identitas mentah; database unique index tetap menjadi pengaman konkurensi.
- `SecurityAdministration` / `AdministrationController`: NIK ikut pembuatan akun secara atomik dan diteruskan dari endpoint, tanpa role/company grant otomatis.
- Blade login, form pengguna baru dan dialog pengaturan NIK memakai UI existing. Tidak mengubah layout global.
- Exception flashing mengecualikan email, NIK dan password. Model User existing tetap menyembunyikan NIK dari serialisasi dan tidak memberikan mass assignment NIK.
- Tes autentikasi/pengaturan identitas diperluas. Skenario last-admin pada tes role disiapkan secara eksplisit di dalam transaksi QA yang di-rollback agar tidak bergantung pada jumlah administrator fixture existing.

Pekerjaan rekonsiliasi dan perubahan dirty lain yang sudah ada dipertahankan; tidak dijalankan rematch, approval, restart worker atau operasi finansial.

## Hasil aktual

| Pemeriksaan | Hasil |
|---|---|
| `AuthenticationTest`, `NikAuthenticationTest`, `UserNikTest`, `UserRoleEditingTest` | **Lulus: 36 tes, 298 assertions** pada schema QA terisolasi |
| Browser Chromium desktop 1366 dan mobile 390 | **Lulus: 34 checks**, [evidence JSON](browser.json) |
| Pint pada LoginRequest, UserNik, SecurityAdministration dan tiga file tes autentikasi/NIK | **Lulus** |
| PHP syntax | **Lulus** pada 9 file PHP terkait |
| Route login | GET/HEAD `login`, POST `login` terdaftar |
| Route pengguna | POST create, active, nik dan roles terdaftar |
| Blade | Form login, tab Pengguna serta modal terkait berhasil dirender oleh feature tests dan browser |
| `git diff --check` pada source terkait | **Lulus** |
| Migrasi QA | Kolom dan indeks unik tersedia; 112 pengguna sebelum/sesudah, tanpa assignment NIK fixture permanen |
| Migrasi database FAROS terkonfigurasi | Kolom, unique index dan migration registry terverifikasi; **8 pengguna sebelum/sesudah, 0 NIK ditetapkan** |

Tes mencakup leading zero, huruf besar/kecil, sesi dan intended URL, logout, salah password, akun nonaktif, CSRF existing, input array/format salah, prioritas field NIK, limit percobaan lintas varian, email transisi sebelum/sesudah assignment, audit gagal menutup autentikasi, privasi flashed input dan audit, penolakan duplikat, kewenangan admin, atomic user creation dan login NIK setelah penciptaan akun.

Runtime QA menggunakan kredensial CRUD yang sengaja tidak memiliki ALTER. Setelah percobaan DDL ditolak, migrasi exact dijalankan lewat koneksi administrator lokal yang dibatasi ke schema QA tersebut; hak runtime tidak diperluas. Verifikasi database aplikasi dilakukan pada koneksi terkonfigurasi dengan pemeriksaan environment/host/port/schema/username dan menolak DB URL/cached config yang berbeda sebelum DDL. Hanya migrasi NIK yang dijalankan, bukan semua migrasi pending.

## Batasan bukti

Browser menampilkan Blade hasil QA dengan CSS dan JavaScript aplikasi melalui server statis loopback milik pengujian. Tombol membuka/menutup modal, fokus input, validasi HTML, leading zero dan ukuran layar diuji; browser tidak login ke akun operasional dan tidak mengirim form. Autentikasi HTTP beserta penyimpanan identitas diuji terpisah melalui feature tests. Screenshot sintetis disimpan di ignored private runtime (`faros-app/storage/app/private/runtime/nik-browser/`), bukan sebagai gambar yang ditambahkan ke Git.

Seluruh suite finansial tidak diulang karena perubahan terbatas pada autentikasi dan administrasi. Tidak ada dependency atau asset aplikasi yang berubah; proyek FAROS existing memakai CSS/JS publik tanpa `faros-app/package.json`, sehingga tidak ada npm build untuk perubahan ini. Tidak ada konfigurasi environment baru yang diperlukan. UAT menggunakan NIK asli masih memerlukan administrator mengisi data pemetaan asli.

## Deployment lain dan rollback

Verifikasi target database dan gunakan PHP yang sesuai dependency proyek. Terapkan hanya migrasi identitas ini melalui kredensial migrator:

```sh
php artisan migrate --path=database/migrations/2026_12_23_000001_add_nik_to_users.php --force
```

Pastikan `users.nik`, `users_nik_unique` dan row migration tersedia; jangan mengisi nomor pengganti. Lalu isi NIK asli melalui UI admin. Sebelum migrasi, pengguna tanpa NIK tetap bisa login dengan email; pengaturan NIK menampilkan instruksi migrasi dan login NIK gagal dengan validasi normal.

Untuk rollback perilaku login, kembalikan hanya source autentikasi/UI yang terkait sambil mempertahankan kolom dan data NIK. Jangan menjalankan rollback schema yang menjatuhkan kolom berisi identitas. PK/FK user, password, role, grant dan relasi finansial tidak diganti. Data dictionary tersedia di [database](../../../technical/database.md).
