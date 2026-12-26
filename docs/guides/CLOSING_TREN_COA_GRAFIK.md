# Grafik Tren COA pada beberapa SBU

Buka Closing -> Tren COA, pilih COA dan periode, lalu Terapkan. Kode/nama yang diterapkan terlihat di atas grafik. Bila belum memilih akun, grafik menampilkan petunjuk memilih COA; aplikasi tidak memilih akun atau membuat nilai contoh secara otomatis.

COA asli suatu perusahaan tetap memiliki identitas sumbernya. Saat beberapa SBU dipilih, COA SMA tidak otomatis dianggap akun PMI atau MAP. Grafik kini memperlihatkan seri per perusahaan dengan nama SBU pada legenda jika mapping konsolidasi belum tersedia. Peringatan menjelaskan bahwa total konsolidasi tetap N/A. Akun yang memiliki mapping sah dan data lengkap pada seluruh SBU tetap ditampilkan sebagai total konsolidasi sesuai pilihan mode.

Sumber yang belum tersedia, misalnya PTI, tetap disebut dalam kebutuhan data per SBU. Hal ini tidak lagi menyembunyikan kurva terverifikasi SMA/PMI/MAP. Nilai diketahui ditampilkan pada baris perusahaan terkait; nilai yang belum terbukti dan total tidak lengkap tetap N/A. Tidak ada asumsi nilai nol atau eliminasi intercompany.

Bila ada sumber yang belum lengkap, rincian transaksi tetap mengikuti penjagaan kelengkapan yang sudah berlaku. Pilih SBU yang datanya lengkap untuk membuka detail angka atau titik grafik. Pemilihan sumber global dan permission tetap berlaku.

Untuk COA yang basis/tanda nilai laporannya belum dipetakan, grafik menggunakan label Saldo GL (debit - kredit) dan tetap menyebut basis laporan Finance UNMAPPED. Nilai negatif berarti neto kredit. Ini jumlah jurnal sebenarnya sejak awal histori yang terverifikasi; klasifikasi dan arah saldo laporan Finance tidak diasumsikan. Bila histori belum lengkap, saldo tetap N/A dengan alasan yang terlihat. SAP dan mapping laporan tidak diubah.

Akun induk mencakup posting langsung dan seluruh anak berdasarkan FatherAccountKey pada COA snapshot sumber, termasuk kode lama yang namanya tidak memakai awalan induk. Posting dihitung satu kali per akun induk terpilih. Contoh yang diperiksa: PMI 2.1.2.11 Hutang Dagang mempunyai 12 anak; November 2026 saldo GL neto kredit Rp9.612.326.268,54. Di grafik debit-kredit tampil negatif. Pilih akun tersebut pada PMI, tentukan periode, lalu Terapkan.

Pemilih COA menampilkan100hasil awal agar tetap cepat. Pencarian mencakup seluruh katalog yang berhak diakses; pilihan tersimpan tetap ada saat pencarian diubah. Gunakan x untuk menghapus pilihan, lalu Terapkan untuk memperbarui grafik.

Muat ulang halaman Closing agar markup perbaikan terbaca. Tidak perlu mengubah konfigurasi SAP atau mengosongkan cache sistem. [Bukti teknis](../reviews/CLOSING_TREND_CHART_20261223.md).


## Daftar akun saat laporan disiapkan ? 24 Desember 2026

Daftar COA kini dibaca dari master SAP terverifikasi tanpa menunggu seluruh histori jurnal. Saat muncul Menyiapkan laporan, COA tetap dapat dicari dan dipilih; kode/nama pilihan tetap terlihat setelah Terapkan. Caption Master COA menunjukkan jumlah akun dan sinkronisasi per SBU. Angka sumber laporan0/1 menunjukkan kesiapan laporan keuangan, bukan berarti master kosong. Bila master atau mata uang/sumber tidak tersedia, buka Ketersediaan master per SBU untuk alasan khusus. PTI menunggu koneksi yang ditunda. Sinkronisasi baru dapat memicu persiapan ulang grafik, tetapi tidak lagi mengosongkan pemilih akun.
