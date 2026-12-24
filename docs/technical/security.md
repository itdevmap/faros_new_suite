# Keamanan aplikasi dan integrasi

**IMPLEMENTED** pada source untuk session, CSRF, namespace, otorisasi dan integritas evidence. Kontrol deployment dan audit dependency terbaru **NOT VERIFIED**.

- Aksi web terproteksi sesi, pengguna aktif, CSRF sesuai route, throttling, dan permission. Role menentukan aksi; company dan sumber menentukan data yang bisa diakses. Error tidak boleh mengungkap credential atau isi bukti privat.
- Login utama menggunakan NIK unik yang dinormalisasi ke huruf besar. Email hanya diterima untuk akun tanpa NIK, termasuk form lama yang tersimpan di browser. Keduanya memakai autentikasi password Laravel yang sama; batas 5 percobaan/60 detik berbagi kunci untuk variasi huruf dan nama field transisi. Status akun aktif, regenerasi sesi, CSRF dan kegagalan audit yang membatalkan autentikasi tetap berlaku. NIK/password/email login tidak di-flash; audit login menyimpan hash identitas existing, bukan nilai mentah. Penggantian NIK memerlukan `admin.users`, tidak mengubah password atau memberikan permission baru.
- Status persetujuan, integritas payload, version lock dan audit HMAC menjaga bukti finansial. Otorisasi diperiksa ulang pada workflow dan query.
- Credential provider tersimpan terenkripsi atau dimuat dari konfigurasi privat. Endpoint SAP mengikuti validasi alamat, TLS dan daftar operasi. OAuth Gmail memakai challenge/state dan scope read-only.
- Upload memakai storage privat, validasi tipe/ukuran, scanner dan checksum. Periksa permission pada download dan preview. Pisahkan schema, kredensial dan storage test.
- Pemeriksaan malware aktif secara default. Administrator server dapat secara eksplisit mengatur `FAROS_MALWARE_SCAN_ENABLED=false` untuk memproses dokumen tanpa antivirus. Hasilnya `skipped`, bukan `clean`, dan dibuktikan oleh audit khusus yang mengikat aktor/perusahaan/checksum/versi; timestamp scanned_at rekening koran tetap NULL. Validator file, checksum, scope dan audit tidak dilewati. Flag database skipped saja tanpa audit autentik tidak dapat dipakai untuk parsing/download. Kembali ke true tidak mengubah skipped menjadi clean.
- Pada deployment, buktikan HTTPS, cookie Secure, akses DB dan storage, backup/restore serta pembatasan log. Gunakan akun runtime CRUD dan migrator terpisah.

Sumber [bootstrap](../../faros-app/bootstrap/app.php), [AccessControl](../../faros-app/app/Services/AccessControl.php), [AuditTrailService](../../faros-app/app/Services/AuditTrailService.php), [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php), [storage](../../faros-app/config/filesystems.php).
