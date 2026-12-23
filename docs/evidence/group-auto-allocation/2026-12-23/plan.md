# Grup unik langsung matched dan dialokasikan

Permintaan pengguna: edit kode saja; pengguna menjalankan rematch sendiri. Tidak menjalankan Laravel, rematch, worker, restart queue, migrasi, pembacaan database operasional, atau approval. Pemeriksaan pada delivery ini hanya pembacaan source/diff dan lint sintaks tanpa bootstrap aplikasi; tes fungsional disiapkan tetapi tidak dieksekusi.

Scope: profil grouping dan label pada Aturan Matching, klasifikasi proposal umum, provenance alokasi grup, tes regresi, dan dokumentasi. Pertahankan pekerjaan lokal lain.

Acceptance: mode global baru unique_balance menerima grup seimbang yang tunggal setelah pencarian lengkap, termasuk tanpa referensi bersama, dan menggunakan jalur existing publishGroup untuk MATCHED beserta seluruh kaki reservasi alokasi. Bentuk N:M memakai pembagian deterministik sesuai urutan komponen yang terekam. Beberapa grup yang berbagi komponen, pasangan tunggal bersaing, pencarian terpotong, bukti kas/scope/mata uang/tanggal yang tidak valid, hold, kasus manusia dan kapasitas terpakai tetap diblokir. Pemeriksaan keunikan mencakup fase N:M bila mode tersebut dapat auto-match.

Profil shared_reference/manual_only yang dipublikasikan dan policy run lama tetap dihormati. Default baru hanya berlaku untuk run baru tanpa override profil khusus. Tidak membuat kasus review untuk grup otomatis; approval/publikasi alokasi final tetap mengikuti workflow existing, terpisah dari status Matched dan reservasi alokasi otomatis.

Tidak ada migrasi atau perubahan database. Rollback melalui delta source/config/view, atau memilih profil shared_reference/manual_only untuk pencarian berikutnya. Histori dan keputusan existing tidak ditulis ulang.
