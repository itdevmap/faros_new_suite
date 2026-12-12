> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Empat kartu ringkasan Rekonsiliasi Bank

Buka Rekonsiliasi Bank > Matching. Setelah perubahan tampilan, tekan Ctrl+F5 sekali. Kartu memakai rekening, sumber/perusahaan, environment, awal periode snapshot SAP dan cut-off terpilih. Status atau pencarian ID dan pagination hanya menyaring daftar; denominator kartu tetap seluruh mutasi dalam cakupan tersebut.

Matched (Sesuai) adalah mutasi berstatus cocok yang masih berlaku. Pencadangan/provisional ikut dihitung; jumlah yang belum approval ditulis terpisah, sehingga label Matched tidak menjadi klaim approval. Perlu Review mencakup ambiguous, discrepancy, partial, hold, returned/rejected dan hasil belum final yang konteks sumber/snapshot/cut-off/kebijakan referensinya berubah. Unmatched mencakup yang belum punya pasangan atau belum diproses. Satu mutasi hanya masuk satu kartu; jumlah tiga kategori sama dengan total, persentase masing-masing memakai total yang sama. Perbedaan pembulatan persentase satu desimal dapat membuat jumlah persentase99,9/100,1 tanpa mengubah jumlah transaksi. Ringkasan Command Center tetap mempunyai indikator tindakan/approval tersendiri yang bukan tiga kategori eksklusif ini.

Bank-to-GL Difference menampilkan **selisih mutasi**, sesuai kalkulator Bank-to-GL existing:

`(saldo akhir rekening koran - saldo awal rekening koran) - jumlah (Debit - Credit) GL bank SAP pada periode yang sama`.

Mata uang/FC dan pemilihan akun GL tetap mengikuti mesin existing. Kartu memilih statement approved terbaru yang tercakup snapshot dan berakhir paling lambat pada cut-off. Tanggal perbandingan ditulis di kartu, sehingga statement Oktober tidak disajikan sebagai bukti saldo18November. Klik nominal selisih untuk membuka tab Bank-to-GL dengan snapshot statement dan cut-off yang persis sama.

Seimbang berarti selisih mutasi persis nol, tanpa toleransi nominal yang dibuat-buat. Nilai nol tidak berarti seluruh transaksi sudah matched: selisih individual positif/negatif dapat saling menutup. Saldo closing GL historis tetap belum tersedia bila bukti sejarah jurnal belum lengkap; nol selisih mutasi tidak menggantikan bukti itu.

Tren hanya muncul bila statement periode sebelumnya yang kontigu dan sejenis juga sah dalam snapshot SAP yang sama. Bulanan dibandingkan bulan penuh sebelumnya; harian dengan hari sebelumnya; rentang lain dengan panjang yang sama. Persentase = `(abs(selisih sekarang) - abs(selisih sebelumnya)) / abs(selisih sebelumnya) *100`. Penurunan besar selisih hijau, kenaikan merah. Bukti sebelumnya tidak ada atau baseline nol: tidak ada persentase rekaan. Bukti utama tidak lengkap: Belum tersedia, bukan Rp0.

Perubahan kartu tidak menambah/mengubah alokasi, approval, policy otomatis atau pengecualian referensi. Data sumber dan hak akses tetap berlaku. Pengujian browser memakai fixture sintetis terisolasi, bukan persetujuan UAT bisnis. [Delivery dan bukti](../reviews/bank-summary-delivery.md).
