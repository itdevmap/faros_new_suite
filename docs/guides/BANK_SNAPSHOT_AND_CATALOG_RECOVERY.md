# Memuat Matching dan Alokasi Multi Dokumen

Perbaikan13Desember2026: snapshot PMI yang besar sekarang diperiksa oleh worker dengan proyeksi khusus Bank. Sistem tetap memeriksa seluruh sumber; hanya rincian invoice untuk perhitungan AR/AP yang tidak disimpan dalam proyeksi Bank. Semua dokumen, nominal, hubungan payment/invoice dan pemeriksaan kapasitas tetap tersedia.

1. Tekan **Ctrl+F5**, lalu buka **Bank → Matching** pada sumber PMI Production, rekening dan cut-off yang sama.
2. Pilih mutasi. Jika bukti sedang disiapkan, biarkan tab terlihat. Persiapan pertama snapshot besar membutuhkan waktu; setelah siap, katalog dimuat dari cache terverifikasi.
3. Buka **+ Tambah Alokasi** untuk mencari dokumen. Gunakan filter/pagination dan sesuaikan nominal jika pembayaran hanya sebagian.
4. Jika muncul tombol **Coba lagi**, pilihan dan nominal yang belum disimpan tetap tersedia. Bila batas persiapan10menit terlampaui, Admin memeriksa worker rekonsiliasi sebelum mengulang. Tidak perlu upload ulang atau sinkronisasi SAP hanya karena cache disiapkan.

Tab tersembunyi menghentikan permintaan polling baru; kembali ke tab melanjutkan pemuatan. Berpindah sumber/rekening memerlukan konteks terbaru; respons dari sumber lama ditolak. Jangan mengirim draft berulang hanya untuk menyegarkan katalog.

Hasil aktual pada13Desember2026 untuk rekening pada gambar:3.767baris GL dan15.941dokumen katalog, halaman pertama15dokumen dan halaman terakhir11dokumen; seluruh15941tetap tersedia. Warm read katalog sekitar0,851detik, controller halaman pertama1,622detik, puncak98MiB pada batas PHP128MiB. Persiapan terakhir109,315detik di CLI512MiB; angka ini pengukuran lokal, bukan jaminan setiap pemuatan.

Empat analisis PMI yang gagal sudah diproses ulang:180mutasi,138Matched sementara,24ambigu dan18perlu review. Matching bukan approval final; kasus ambigu/perlu review tetap membutuhkan pemeriksaan bukti. Mata uang lokal PMI IDR telah ditetapkan berdasarkan konfirmasi pengguna. Tidak ada approval keuangan atau posting SAP yang dilakukan oleh perbaikan ini.

Lihat [laporan pengujian dan bukti](../reviews/BANK_SNAPSHOT_CAPACITY_20261213.md).
