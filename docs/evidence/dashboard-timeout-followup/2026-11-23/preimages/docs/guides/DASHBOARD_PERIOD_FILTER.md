# Filter periode Dashboard Keuangan

1. Buka Dashboard Keuangan, lalu **Filter periode & laporan rinci** di bagian bawah.
2. Isi **Dari tanggal** dan **Cut-off**, kemudian klik **Terapkan Periode**. Proses ini membaca data lokal dan tidak menjalankan sinkronisasi atau posting SAP.
3. Tunggu halaman selesai dimuat. Pada data SMA yang diperiksa 23 November 2026, Oktober memerlukan sekitar 15 detik dan rentang Oktober–November sekitar 19 detik; ini pengukuran lokal, bukan jaminan kecepatan untuk semua data.

Contoh berdasarkan data yang tersedia:

| Rentang | Makna |
|---|---|
| 1–31 Oktober 2026 | 259 mutasi Oktober. Hanya 2 alokasi memenuhi bukti pada cut-off 31 Oktober; alokasi yang disetujui 18 November tidak dihitung mundur. Analisis AR/AP untuk cut-off 31 Oktober belum tersedia. |
| 1–18 November 2026 | Tidak ada mutasi bank November; AR/AP menggunakan analisis sumber pada cut-off 18 November. |
| 1 Oktober–18 November 2026 | 259 mutasi, 223 terbukti matched dalam FAROS (86%); AR 631/1172, AP 159/328. |

Perusahaan, sumber, environment dan currency tetap mengikuti izin serta konteks global. Rentang tanggal tidak menambah akses. Tanggal awal sesudah cut-off ditolak dengan validasi. Status matched tidak menyatakan semua saldo Bank-to-GL, forecast atau closing sudah lengkap. Akun kedua masih memerlukan bukti rekening koran sendiri.

Jika tab masih menampilkan halaman 500 lama, muat ulang Dashboard dengan **Ctrl+F5**, kemudian terapkan ulang filter. Jangan mengulang transaksi keuangan; filter ini hanya GET.
