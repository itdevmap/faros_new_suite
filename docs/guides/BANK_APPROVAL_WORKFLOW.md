# Memproses review dan approval Bank

## Exact match otomatis (perubahan atas instruksi pengguna, 12 Desember 2026)

Jika kebijakan approval otomatis Bank Production diaktifkan secara eksplisit, pasangan **exact unik yang memenuhi seluruh pemeriksaan** diselesaikan worker sampai **Disetujui otomatis / FINALIZED**. Tidak perlu klik Terima Saran ke Draft, Submit, Review dan Approve per transaksi. Buka Matching pada perusahaan/sumber/rekening yang benar; progres sistem ditampilkan dan hasil diperbarui setelah worker selesai. GET halaman membaca status; request otomatis memakai POST berizin dan worker existing. Publikasi bukti baru juga memicu jalur existing.

Skor90/100 atau label Matched sementara saja belum cukup jika bukti berubah, kandidat ambigu, kapasitas sudah digunakan, ada Hold/Return/Reject, atau hak/kebijakan tidak berlaku. Kasus tersebut tetap diperiksa melalui alur manual di bawah. Approval otomatis FAROS mencatat keputusan sistem dan alokasi final; tidak membuat pembayaran/jurnal SAP dan tidak menjadikan seluruh rekening bank seimbang.

Pengaturan tersimpan sebagai kebijakan audit bertanda tangan. Pada lingkungan lokal proyek ini, administrator berwenang dapat memeriksa `php scripts/bank-production-auto.php status`; `disable` menonaktifkan izin otomatis Production dengan mempertahankan pengaturan Testing sebelumnya. `enable` mengaktifkan izin Production exact dan mempertahankan batas nominal yang ada. Helper ini terbatas pada runtime/database/source lokal yang ditentukan; bukan endpoint publik. Hak bank.match.view/create/submit/review/approve dan grant perusahaan tetap wajib. Tidak ada penambahan role otomatis.

Alur manual berikut tetap berlaku untuk kasus yang memerlukan keputusan manusia; pemisahan pembuat/reviewer/approver Production tetap diterapkan pada jalur manual. Pengaturan mode uji satu akun tidak digunakan untuk mengaktifkan otomatisasi Production.

Buka **Rekonsiliasi Bank > Matching**, dengan perusahaan, sumber, rekening dan cut-off yang sesuai. Tekan Ctrl+F5 jika tombol baru belum terlihat.

1. Filter **Matched**, lalu pilih transaksi yang akan diajukan.
2. Pada bagian **Pengajuan Review & Approval**, klik **Terima Saran ke Draft**. Sistem memeriksa ulang bukti dan kapasitas melalui workflow existing. Aksi ini membuat draft kasus FAROS.
3. Klik **Buka Review & Approval**. Halaman menuju bagian **Review & Approval Actions**.
4. Pembuat draft memilih **Submit Review**. Reviewer memeriksa bukti lalu memilih **Review Bukti**. Approver yang berwenang memilih **Approve FAROS**.

Pada Production, pembuat, reviewer dan approver harus berbeda. Tombol aktif mengikuti status kasus, izin dan pemisahan tugas. Pengaturan izin ada pada administrasi, sedangkan pemrosesan approval rekonsiliasi tetap di halaman Bank tersebut.

Kasus yang sudah dibuat juga dapat dibuka melalui **Riwayat Kasus & Snapshot > Buka Bukti**. Bagian **Proses beberapa kasus** menyediakan aksi batch untuk kasus yang dipilih pada halaman, jika fitur dan hak akses tersedia. Proposal matching harus sudah menjadi kasus terlebih dahulu; batch tidak mengubah90proposal menjadi90approval sekaligus.

Angka **Matched belum final** mencakup hasil matching yang belum diajukan, draft, atau sedang melalui review/approval. Itu berbeda dari jumlah pengajuan yang sudah siap disetujui approver. Hold, returned/rejected, perubahan sumber/cut-off dan bukti yang tidak valid tetap ditangani melalui alur existing; tombol baru tidak melewati pemeriksaan tersebut.

Approval FAROS menyimpan hasil rekonsiliasi dalam FAROS dan tidak melakukan posting SAP. Panduan ini bukan instruksi untuk menyetujui semua transaksi tanpa memeriksa buktinya.
