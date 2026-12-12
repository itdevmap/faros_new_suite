> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Pengecualian sementara kecocokan referensi bank

19 November 2026. Instruksi pengguna: **“Untuk rincian skor ‘referensi bank cocok dengan SAP’ di non aktifkan sementara, dianggap sudah terpenuhi karena saya butuh sosialisasi ke yang bersangkutan.”** Instruksi ini mengubah syarat referensi pada pencarian baru; keputusan sebelumnya tentang otomatisasi match dan approval global tanpa batas nominal tetap berlaku.

Saat pengecualian aktif, komponen referensi mendapat bobot penuh dan syarat referensi dianggap terpenuhi. Dengan bobot default nilainya30. Contoh sebelumnya60 =30 nominal +0 referensi +20 hubungan dokumen +10 tanggal +0 mitra bisnis menjadi90 pada evaluasi baru. Bobot lain dan rumus tanggal tidak berubah. Tidak ada ambang skor baru untuk approval.

Sistem tetap menyimpan hasil kecocokan referensi **asli** sebagai belum cocok/tidak tersedia jika memang demikian. Field referensi bank/SAP, file asli dan hasil lama tidak diubah. Di Rincian skor muncul **“Referensi (pengecualian sementara)”**, poin penuh dan penjelasan bahwa referensi asli belum terbukti. Pada Alasan & hubungan dokumen, syarat referensi ditandai **“Pengecualian sementara”**. Halaman menampilkan banner bahwa pengecualian aktif untuk seluruh sumber/perusahaan yang berwenang.

Pengecualian berlaku **sampai dinonaktifkan kembali**, tanpa tanggal kedaluwarsa yang diasumsikan. Cakupannya global mengikuti keputusan pengguna sebelumnya. Kewenangan pelaksana per perusahaan dan aturan runtime/Testing yang sudah berlaku tetap wajib; pengecualian tidak memberi akses perusahaan baru dan tidak melewati independensi Production atau menulis dokumen bisnis SAP.

Hanya satu syarat yang dikecualikan. Sistem tetap memeriksa nominal tersisa exact, arah dana, mata uang, hubungan dokumen/jurnal/rekening, cakupan pencarian, tanggal maksimal7hari dan cut-off, kapasitas/reservasi, hold, keputusan pengembalian/penolakan, hak akses dan workflow approval. Pasangan harus unik. Dua kandidat exact tetap ambigu; keterbatasan cakupan/kandidat tetap review. Sistem mengevaluasi seluruh baris GL searah pada jendela tanggal yang relevan, termasuk kapasitas sisa setelah alokasi parsial, agar referensi yang dinonaktifkan tidak membuat pasangan tampak unik secara keliru.

Untuk memulihkan pemeriksaan referensi, pengelola dengan hak konfigurasi membuka **Rekonsiliasi Bank → Matching**, lalu menekan **Aktifkan kembali validasi referensi** pada banner. Tindakan ini membuat revisi audit baru dan memicu evaluasi memakai referensi ketat. Pengguna tanpa hak konfigurasi tidak dapat mengubahnya melalui tampilan ataupun endpoint.

Jika aturan berubah saat pekerjaan berjalan, hasil lama tetap tersimpan tetapi tidak dapat digunakan untuk melanjutkan approval otomatis. Tahap submit/review/approve pada kasus yang terkait pengecualian juga memeriksa revisi terkini melalui workflow asli, termasuk jalur batch. Reservasi lama yang belum menjadi kasus dilepas secara diaudit saat evaluasi aman dengan aturan baru; kasus, hold dan alokasi final tidak dilepas diam-diam. Pengembalian/penolakan kasus oleh pihak berwenang tetap dapat dilakukan.

Approval yang sudah sah sebelum penonaktifan tetap disimpan. Penonaktifan tidak membalikkan snapshot/alokasi keuangan. Kasus yang masih tertahan perlu evaluasi/review melalui jalur yang berwenang. Akun/rekening menunggu approval otomatis selesai sebelum menerima konteks matching lain agar hasil/reservasi tidak saling tertimpa.

Pengelola teknis dapat menggunakan helper CLI yang dibatasi ke database lokal existing:

```powershell
php scripts/bank-reference-exception-runtime.php --reference=off
```

Perintah tersebut memulihkan kebijakan, tanpa menghapus riwayat atau membalik approval. Aktivasi ulang harus mengikuti instruksi pengguna dan kewenangan konfigurasi yang sah. Setelah perubahan source aplikasi/engine, worker rekonsiliasi perlu dimuat ulang secara kooperatif; tombol kebijakan sehari-hari tidak memerlukan perubahan source.

Tekan Ctrl+F5 untuk melihat banner dan rincian terbaru. Tidak perlu mengunggah ulang statement. Penanda pengecualian dan audit tetap diperlukan untuk membedakan keputusan kebijakan dari bukti eksternal yang benar-benar cocok.
