# Dokumen Bank dan rekening koran

**IMPLEMENTED** untuk upload, parsing dan approval. Cakupan OCR setiap penerbit **NOT VERIFIED**.

**Inbox Masuk** menampilkan dokumen bank yang masih dipindai, perlu diproses, siap diajukan, atau dikembalikan untuk diperbaiki. Pilihan **Jenis dokumen** menyediakan Bank dan Kartu Kredit sesuai izin. **Upload Dokumen**, **Email Gmail**, dan pemeriksaan dokumen dibuka sebagai modal.

1. Di dialog **Upload Dokumen** atau halaman **Upload Manual**, cocokkan nomor lengkap pada pilihan **Master Rekening Bank** dengan rekening koran. Pilihan hanya memuat rekening aktif yang dapat diunggah pada perusahaan dan sumber terpilih. Unggah PDF, CSV atau XLSX sesuai batas intake. Attachment juga dapat berasal dari [Email Inbox](email.md).
2. Berkas dipindai di karantina privat. Modal **Detail Dokumen** memantau pemindaian dan parsing. Setelah scan lulus, buka **Periksa PDF / OCR** atau **Mapping CSV / Excel** di Inbox untuk memeriksa atau memperbaiki hasil. Dokumen yang dikembalikan muncul kembali di Inbox.
3. Dokumen yang diajukan berpindah ke **Review & Approval**. Pilih **Buka untuk Review**, periksa bukti dan mutasi di modal, lalu pilih **Review Bukti** atau **Kembalikan ke Maker**. Setelah review, approver yang berbeda membuka **Buka untuk Approval** dan menyetujui dokumen di modal. Tindakan yang berhasil menutup modal dan memperbarui antrean.
4. Fingerprint mutasi serta link snapshot melindungi ledger dari penghitungan ulang saat dokumen overlap. Mutasi approved menjadi input [Rekonsiliasi Bank](bank-reconciliation.md).

**Riwayat** menampilkan satu baris per dokumen dengan waktu diterima, rekening, status scan, status parsing, dan tahap persetujuan. Gunakan **Lihat Rincian** untuk melihat waktu scan, percobaan parsing, mutasi dan jejak persetujuan. Tabel dapat digeser secara horizontal pada layar sempit. Unduhan asli tersedia setelah scan bersih. [Konfigurasi scanner](../operations/configuration.md).

Filter **Untuk saya** menampilkan antrean sesuai peran, akses perusahaan, dan tahap yang dapat diproses pengguna. Filter **Menunggu review** dan **Menunggu approval** memperlihatkan dokumen dalam lingkup akses pengguna. Formulir di modal memakai revisi sumber global dan versi dokumen terpilih. Modal menampilkan informasi apabila perusahaan masih memerlukan reviewer atau approver independen. [StatementIntake](../../faros-app/app/Services/Intake/StatementIntake.php) · [StatementParsing](../../faros-app/app/Services/Parsing/StatementParsing.php) · [StatementWorkflow](../../faros-app/app/Services/Parsing/StatementWorkflow.php).
