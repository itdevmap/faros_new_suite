> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Membaca monitoring rekening bank

Buka Dashboard → Monitoring Rekonsiliasi. Untuk menghilangkan filter tanggal lama, buka `/dashboard?mode=operational`; pilihan sumber global tetap berlaku. Setelah pembaruan kode, gunakan Ctrl+F5.

Periode default bank mengikuti statement approved terbaru dalam rekening/sumber/perusahaan/environment yang boleh dilihat. Kartu AR/AP tetap memakai tanggal snapshot SAP yang tercantum pada kartu tersebut. Karena itu tanggal bank dan AR/AP dapat berbeda; lihat keterangan periode tepat di atas enam kartu bank.

| Kartu | Makna |
|---|---|
| Rekening Aktif | Rekening aktif sesuai sumber dan hak akses |
| Statement Diterima | Jumlah dokumen tidak superseded, tervalidasi dan bukti sumber lolos pemeriksaan, yang beririsan dengan periode. Dokumen yang masih review dapat dihitung diterima; approval tetap terpisah. Satu dokumen dihitung sekali, bukan per transaksi. |
| Statement Belum Diterima | Jumlah **rekening** tanpa dokumen tervalidasi pada periode tersebut. Bukan jumlah file yang diperkirakan harus diunggah atau klaim keterlambatan. |
| Total Transaksi | Transaksi bank approved pada tanggal terpilih; dokumen belum approved belum membuat transaksi rekonsiliasi |
| Matched Auto / Manual | Status matching terkini yang telah diautentikasi, dipisahkan berdasarkan asal. Finalized merupakan subset, bukan tambahan. |
| Perlu Tindakan | Status review/ambigu/hold/discrepancy, partial/unmatched atau matched yang masih membutuhkan workflow |

Angka kewajiban expected/terlambat/pending ditampilkan terpisah. Tanpa jadwal penerimaan resmi, tampil **Belum diatur**, bukan nol. Monitoring Rekening memperlihatkan jumlah dokumen aktual dan keterangan jadwal per rekening. Dokumen parsial tidak membuktikan seluruh kewajiban harian/bulanan terpenuhi. Jika bukti dokumen gagal diverifikasi, dokumen tidak masuk hitungan penerimaan dan peringatan tampil untuk pemeriksaan di Rekening Koran.

Filter tanggal manual tetap berlaku. Jika November belum mempunyai statement, angka transaksi November memang nol; gunakan **Lihat periode statement tersedia** untuk kembali ke rentang statement approved terakhir. Sistem tidak mencampurkan transaksi Oktober ke November.

Verifikasi lokal 22 November 2026, SMA/Testing/source1: bank 1–31 Oktober, 2 rekening, 1 dokumen diterima, 1 rekening belum ada dokumen, 259 transaksi, Auto223/Manual0, Perlu Tindakan36. AR/AP tetap snapshot18November. Angka merupakan data tersimpan, bukan koneksi SAP live pada saat Dashboard dibuka. Untuk rekening kedua, unggah statement yang benar melalui proses pemeriksaan/validasi/approval existing; tidak perlu mengunggah atau menyetujui ulang statement pertama.
