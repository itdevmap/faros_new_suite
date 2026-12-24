# Otorisasi & Audit

**IMPLEMENTED** untuk role, user, menu/action permission, company access, approval policy dan audit trail.

**Login NIK (24 Desember 2026).** Form login memakai NIK. Administrator mengelola NIK melalui **Otorisasi & Audit → Pengguna → Atur NIK** atau saat membuat pengguna. NIK disimpan sebagai teks unik maksimal 64 karakter; angka nol di depan dipertahankan, spasi tepi dibuang, huruf dinormalisasi menjadi huruf besar. Format menerima huruf/angka di awal lalu huruf, angka, titik, garis bawah, garis miring, atau minus. Tidak ada asumsi NIK harus 16 digit.

Akun tanpa NIK masih dapat masuk dengan email melalui kolom yang sama. Form email lama juga diterima untuk akun tanpa NIK. Setelah NIK disimpan, login menggunakan NIK dan password existing; email akun tersebut tidak lagi menjadi identitas login. Password, role maupun company grant tidak diubah. Pembuatan akun dari UI meminta NIK; service tetap menerima pemanggil lama tanpa NIK selama transisi. Akun baru dengan NIK duplikat dibatalkan seluruhnya, termasuk penciptaan user.

Migrasi aditif `2026_12_23_000001_add_nik_to_users` telah diterapkan pada database FAROS terkonfigurasi yang diverifikasi pada 24 Desember 2026: kolom dan indeks unik tersedia, jumlah pengguna tetap 8. Dalam instruksi lanjutan, pengguna mengizinkan identitas berurutan mulai `00001`; kedelapan akun existing kemudian memperoleh NIK `00001`–`00008` mengikuti urutan ID. Ini nomor login yang disetujui pengguna, bukan klaim nomor identitas pemerintah. Tidak ada generator otomatis untuk pengguna baru. [Verifikasi assignment](../evidence/nik-login/2026-12-24/sequential-assignment.md).

Deployment lain perlu menerapkan migrasi exact tersebut. Assignment memerlukan `admin.users` dan diaudit tanpa nilai NIK mentah; kolom tersembunyi dari serialisasi umum dan tidak disimpan sebagai flashed input. Sebelum migrasi, email akun lama tetap dapat dipakai dan pengaturan NIK menampilkan petunjuk migrasi. [Verifikasi dan panduan deployment](../evidence/nik-login/2026-12-24/verification.md).

Izin lihat, mutasi dan approve dipisah. Company grant, source, status user dan versi tetap diperiksa pada server. Matriks approval mendukung binding dan versi. Tahapan baru memerlukan aktor independen. Signature lama dipertahankan untuk histori.

FAROS utama menggunakan `FAROS_SYSTEM_ADMIN_FULL_PERMISSIONS=true` agar instalasi katalog menetapkan seluruh permission terdaftar untuk `system_admin`. Company Access tetap diberikan per akun dan perusahaan. Administrator aktif di database utama mendapat akses lihat dan approve untuk SMA melalui perubahan yang tercatat di audit trail.

`system_admin` aktif dengan permission `admin.access` dapat memberi akses lihat dan scope approval kepada akunnya sendiri melalui Company Access. Pengaktifan ulang perusahaan memakai `admin.companies`. Grant dan aktivasi tercatat di audit trail. Permission approval, matriks workflow, dan pemisahan aktor tetap berlaku pada transaksi.

Tab **Action Permissions** mengelompokkan kode aktif berdasarkan modul serta menampilkan deskripsi, scope dan status penetapan per role. Cari menggunakan nama modul, kode, atau deskripsi. Penetapan role khusus tetap mengikuti mekanisme review dan simpan yang ada. Company grant dan grant approval dikelola pada kontrol existing. [Inventaris dan full role matrix](../reviews/faros-permission-inventory.md)

Pada tab **Roles**, tabel **Menu & Action Access Matrix** menempatkan menu dan tindakan di baris serta role di kolom. Gulir tabel ke samping pada layar sempit untuk membaca semua role. Kolom menu tetap terlihat.

Audit mencatat scope, status dan checksum atau identitas evidence. Verifikasi chain memerlukan izin. Dokumen atau snapshot approved mengikuti guard integritas tiap domain.

Sumber [AdministrationController](../../faros-app/app/Http/Controllers/AdministrationController.php), [AccessControl](../../faros-app/app/Services/AccessControl.php), [ApprovalPolicy](../../faros-app/app/Services/ApprovalPolicy.php), [AuditTrailService](../../faros-app/app/Services/AuditTrailService.php). Lihat [keamanan](../technical/security.md).
