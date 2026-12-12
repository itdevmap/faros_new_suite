# Keamanan aplikasi dan integrasi

**IMPLEMENTED** pada source untuk session, CSRF, namespace, otorisasi dan integritas evidence. Kontrol deployment dan audit dependency terbaru **NOT VERIFIED**.

- Aksi web terproteksi sesi, pengguna aktif, CSRF sesuai route, throttling, dan permission. Role menentukan aksi; company dan sumber menentukan data yang bisa diakses. Error tidak boleh mengungkap credential atau isi bukti privat.
- Status persetujuan, integritas payload, version lock dan audit HMAC menjaga bukti finansial. Otorisasi diperiksa ulang pada workflow dan query.
- Credential provider tersimpan terenkripsi atau dimuat dari konfigurasi privat. Endpoint SAP mengikuti validasi alamat, TLS dan daftar operasi. OAuth Gmail memakai challenge/state dan scope read-only.
- Upload memakai storage privat, validasi tipe/ukuran, scanner dan checksum. Periksa permission pada download dan preview. Pisahkan schema, kredensial dan storage test.
- Pada deployment, buktikan HTTPS, cookie Secure, akses DB dan storage, backup/restore serta pembatasan log. Gunakan akun runtime CRUD dan migrator terpisah.

Sumber [bootstrap](../../faros-app/bootstrap/app.php), [AccessControl](../../faros-app/app/Services/AccessControl.php), [AuditTrailService](../../faros-app/app/Services/AuditTrailService.php), [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php), [storage](../../faros-app/config/filesystems.php).
