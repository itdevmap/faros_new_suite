> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard yang sama untuk simulasi dan operasional

Tekan Ctrl+F5. Pilih sumber global lalu buka Dashboard. Kedua mode sekarang menempatkan bagian yang sama pada posisi yang sama: Bank Difference, Piutang Outstanding, Utang Outstanding, Projected Cash; grafik Tren Arus Kas dan Progress Rekonsiliasi; Weekly Budget, Closing Readiness, Alert & Tindak Lanjut dan Recent Activity.

Grafik: pilih Aktual & Proyeksi, Arus Kas Masuk, atau Arus Kas Keluar; pilih3/5minggu. Lihat angka membuka tabel exact. Tidak ada titik data untuk nilai yang belum memiliki bukti. Working Capital dibaca melalui perhitungan existing hanya bila akun mempunyai working_capital.view pada semua perusahaan terpilih. Cut-off grafik adalah Minggu terakhir pada/sebelum tanggal cut-off Dashboard; as-of tetap tanggal Dashboard, ditulis terpisah. Saldo Kas Actual pada panel samping memakai bukti bank sesuai tanggal Dashboard. Tidak ada saldo provisional yang otomatis dipakai.

Weekly Budget menampilkan baseline AR+AP dan realisasi AR+AP, bukan net cash. Pilih minggu melalui dropdown. Actual minggu berjalan/future atau evidence tidak lengkap tetap Belum tersedia; serapan tidak dibuat0%. Projected Cash mengikuti forecast minggu pertama dari Working Capital; proposal funding draft tidak dihitung sebagai kas.

Progress Bank = mutasi matched yang sudah dibuktikan dalam periode dibagi jumlah mutasi dalam scope. Progress AR/AP = jumlah control lengkap dibagi control yang diperiksa, bukan persentase invoice settled. Tanpa denominator/bukti, ring menampilkan tanda kosong, bukan0%. Readiness dalam scope tidak menjadi approval closing; checklist independen tetap belum disahkan.

Recent Activity berasal dari timestamps jejak workflow yang sudah diverifikasi engine laporan. Tidak ada aktivitas ilustratif dalam mode operasional. Alert mengikuti exception scope; daftar kosong bukan sertifikasi kesiapan seluruh perusahaan.

Untuk filter tanggal/currency/control/SLA, laporan rinci, simpan snapshot dan riwayat: buka Filter & laporan rinci di bawah dashboard, lalu Buka filter. Tab Bank/AR/AP/Exceptions/SLA/Closing Readiness/Riwayat dan snapshot lama tetap tersedia. Source tetap mengikuti kontrol global, hak akses/capture/export lama tetap diperiksa server. Halaman detail memiliki tampilan laporan agar kontrol analisis tetap lengkap. Pergantian tampilan tidak login/sync/posting SAP, review, approve atau mengubah data secara otomatis.
