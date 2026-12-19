# Otorisasi & Audit

**IMPLEMENTED** untuk role, user, menu/action permission, company access, approval policy dan audit trail.

Izin lihat, mutasi dan approve dipisah. Company grant, source, status user dan versi tetap diperiksa pada server. Matriks approval mendukung binding dan versi. Tahapan baru memerlukan aktor independen. Signature lama dipertahankan untuk histori.

FAROS utama menggunakan `FAROS_SYSTEM_ADMIN_FULL_PERMISSIONS=true` agar instalasi katalog menetapkan seluruh permission terdaftar untuk `system_admin`. Company Access tetap diberikan per akun dan perusahaan. Administrator aktif di database utama mendapat akses lihat dan approve untuk SMA melalui perubahan yang tercatat di audit trail.

`system_admin` aktif dengan permission `admin.access` dapat memberi akses lihat dan scope approval kepada akunnya sendiri melalui Company Access. Pengaktifan ulang perusahaan memakai `admin.companies`. Grant dan aktivasi tercatat di audit trail. Permission approval, matriks workflow, dan pemisahan aktor tetap berlaku pada transaksi.

Tab **Action Permissions** mengelompokkan kode aktif berdasarkan modul serta menampilkan deskripsi, scope dan status penetapan per role. Cari menggunakan nama modul, kode, atau deskripsi. Penetapan role khusus tetap mengikuti mekanisme review dan simpan yang ada. Company grant dan grant approval dikelola pada kontrol existing. [Inventaris dan full role matrix](../reviews/faros-permission-inventory.md)

Pada tab **Roles**, tabel **Menu & Action Access Matrix** menempatkan menu dan tindakan di baris serta role di kolom. Gulir tabel ke samping pada layar sempit untuk membaca semua role. Kolom menu tetap terlihat.

Audit mencatat scope, status dan checksum atau identitas evidence. Verifikasi chain memerlukan izin. Dokumen atau snapshot approved mengikuti guard integritas tiap domain.

Sumber [AdministrationController](../../faros-app/app/Http/Controllers/AdministrationController.php), [AccessControl](../../faros-app/app/Services/AccessControl.php), [ApprovalPolicy](../../faros-app/app/Services/ApprovalPolicy.php), [AuditTrailService](../../faros-app/app/Services/AuditTrailService.php). Lihat [keamanan](../technical/security.md).
