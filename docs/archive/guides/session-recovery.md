> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Pemulihan halaman ketika sesi sibuk

FAROS mengurutkan permintaan dari sesi browser yang sama agar halaman lama tidak menimpa pilihan sumber baru dari tab lain. Pesan sesi sibuk berarti permintaan berikutnya belum dapat memperoleh giliran. Sesi/izin/sumber tidak perlu dihapus atau diatur ulang.

Perbaikan22November2026 mempertahankan pengurutan tersebut, menambahkan pelepasan kunci milik request saat PHP berhenti mendadak, serta menyediakan halaman pemulihan mint. Halaman GET akan mencoba dimuat ulang maksimal3kali. Anda dapat menghentikan percobaan atau memilih **Coba lagi sekarang**. Jika JavaScript/penyimpanan browser tidak tersedia, pemulihan dilakukan manual.

**Pengiriman formulir tidak diulang otomatis.** Jika terjadi saat mengirim, buka pilihan sumber/periksa hasil terakhir sebelum mengirim ulang. Saat memilih sumber melalui header, halaman lama tetap ditampilkan dan kontrol diaktifkan kembali setelah respons sesi sibuk; tidak diarahkan paksa ke halaman kosong.

Jika halaman teks lama masih terbuka, muat ulang `/context` sekali untuk memakai penanganan terbaru. Tidak perlu menghapus cookie, cache, sesi, data keuangan, atau menjalankan ulang sinkronisasi SAP.

Proses yang dihentikan paksa oleh OS masih mengandalkan masa berlaku kunci; jangan memaksa membuka kunci request lain. Jika masalah berulang, laporkan menu dan waktu kejadian agar query lambatnya dapat ditelusuri. Perbaikan ini memulihkan sesi setelah request terhenti; tidak menyatakan seluruh penyebab query lambat sudah selesai.

Dashboard Monitoring yang dibuka tanpa pilihan periode kini mengikuti cut-off sumber SAP terbaru. Periode yang Anda isi sendiri tetap dipertahankan.
