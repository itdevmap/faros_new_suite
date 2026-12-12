> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Pengujian workflow dengan satu akun

Pengaturan ini disediakan atas permintaan pengguna untuk role penguji seperti `super_user`. Nama role atau full permission saja tidak mengaktifkan pengecualian; role harus memiliki `testing.workflow.single_actor`. Pengecualian hanya bekerja ketika aplikasi berjalan dalam runtime local/testing dan dokumen berada pada environment Testing.

## Mengatur melalui menu
1. Buka **Otorisasi & Audit / Administrasi - Roles**.
2. Pilih role **super_user** (atau role khusus penguji yang aktif).
3. Pada kartu **Pengujian dengan Satu Akun**, pilih **Aktif - Testing saja**, lalu **Simpan Mode Pengujian**.
4. Untuk mengembalikan pemisahan tugas, pilih **Nonaktif - pisahkan akun**. Hak diperiksa kembali pada tindakan berikutnya; tidak perlu membuat akun baru.

Admin dengan `admin.roles` boleh mengubah pengaturan khusus ini pada role miliknya sendiri. Ini merupakan pengecualian terbatas yang diotorisasi pengguna; pengelolaan permission umum, grant perusahaan dan role sistem tetap memakai kontrol existing. Role sistem tidak dapat diubah melalui kartu ini. Tidak ada pemberian full permission/grant perusahaan otomatis.

## Menguji CSV yang sudah diunggah
1. Ctrl+F5, lalu **Rekening Koran - Riwayat - Lihat Hasil / Preview** pada dokumen sebelumnya.
2. Periksa Bersih, Parsing100%, Validasi100%, dan status Diajukan review otomatis; cocokkan hasil dengan sumber asli.
3. Buka tab **Review & Approval**. Banner menjelaskan mode uji satu akun aktif.
4. Klik **Review Bukti**. Setelah berhasil, klik **Approve for Reconciliation** dengan akun yang sama.
5. Approval rekening koran membuat snapshot FAROS/transaksi yang layak dipakai dalam rekonsiliasi. Ini belum berarti transaksi Bank Matched, invoice lunas atau SAP diposting.
6. Refresh; tindakan berulang tidak boleh menggandakan snapshot/transaksi.

Mode berlaku juga pada tahap review/approval workflow Rekonsiliasi Bank, AR/AP, dan Working Capital yang memakai guard yang sama. Setiap tindakan tetap memerlukan permission masing-masing dan grant perusahaan; transaksi antarperusahaan memerlukan scope pada seluruh perusahaan yang terlibat. Financial stage tidak otomatis diklik oleh sistem. Pengecualian membership role tahap pada Approval Matrix tetap mensyaratkan policy/binding/tanda tangan/amount/namespace yang valid dan permission tahap aktual.

## Kontrol yang tetap berlaku
Scan bersih autentik, validasi sumber, checksum, versi, urutan submit?review?approve, cut-off, kapasitas dan larangan duplikasi tetap diperiksa. Production selalu memerlukan pemisahan identitas; runtime production juga menolak pengecualian untuk dokumen Testing. Pengaturan ini tidak mengubah SAP.

Audit Trail mencatat `testing.workflow_configured`, `testing.workflow_exception_used` dan substitusi role policy `testing.workflow_role_exception_used`. Pencatatan dan mutasi workflow satu transaksi. Laporan memverifikasi bukti exception yang ditandatangani untuk snapshot Testing; mematikan mode tidak menghapus riwayat approval yang sah.

Batas cakupan: pengaturan ini untuk pengujian workflow transaksi keuangan, bukan penghapusan pembatasan konfigurasi umum atau publisher independen Approval Matrix. CSV kosong tanpa transaksi masih memakai mapping eksplisit existing; tidak ada perubahan parser dalam pekerjaan ini.
