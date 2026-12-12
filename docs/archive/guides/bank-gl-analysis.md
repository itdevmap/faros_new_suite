> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Analisis Bank-to-GL

Buka **Rekonsiliasi Bank → Bank-to-GL**. Sumber global dan rekening tetap mengikuti hak akses. Sistem otomatis memilih rekening koran approved terbaru yang seluruh periodenya tercakup snapshot SAP dan tidak melewati cut-off layar. Pilihan rekening koran lain dapat diterapkan melalui formulir GET; tidak ada posting ke SAP atau approval dari halaman ini.

Periode rekening koran dapat lebih pendek daripada batas snapshot SAP. Contoh: rekening koran1–31Oktober, snapshot tersedia sampai18November; perbandingan memakai Oktober pada kedua sisi. Cut-off18November tidak berarti bank mempunyai rekening koran November.

| Nilai | Cara membaca |
|---|---|
| Mutasi bank | Kredit bank − debit bank; harus sama dengan saldo akhir − saldo awal rekening koran |
| Mutasi GL | Debit − kredit pada akun bank SAP, dengan mata uang yang terbukti dan tanggal yang sama |
| Selisih mutasi neto | Mutasi bank − mutasi GL |
| Uang masuk / keluar | Nilai bruto pada masing-masing sisi; perbedaan masuk dan keluar dapat saling menutup sehingga neto nol |
| Saldo GL historis | Hanya tersedia jika riwayat jurnal lengkap sejak awal terbukti; saldo COA saat ini tidak menggantikannya |
| Sisa alokasi | Nominal yang belum dialokasikan final di FAROS saat halaman dibaca; terpisah dari status Matched sementara dan SAP Internal Reconciliation |

Analisis sistem juga menjelaskan alasan matching belum selesai. Pada bukti saat diperiksa,28mutasi mempunyai beberapa kandidat exact;8mutasi belum memenuhi seluruh bukti. Dari kandidat teratas kelompok8tersebut,7nominal sisanya berbeda dan1hubungan dokumen belum terbukti. Satu kandidat dapat mempunyai beberapa alasan, sehingga angka alasan bukan kategori invoice/payment yang boleh dijumlahkan sembarangan. Hasil dari snapshot/cut-off/kebijakan lain diberi label perlu analisis terbaru.

Rincian harian membantu menemukan perbedaan tanggal dan nominal. Daftar sisa menampilkan20baris per halaman. **Buka mutasi** menuju Matching dengan rekening, snapshot, cut-off dan transaksi yang sama. Kandidat dan approval tetap mengikuti engine existing; halaman Bank-to-GL tidak menandai transaksi matched hanya karena jumlah akhirnya sama. IP/OP, invoice dan JE yang mewakili kas yang sama tidak dijumlahkan dua kali.

Jika jurnal yang belum dialokasikan mempunyai baris berlawanan pada jurnal/rekening/tanggal yang sama dengan neto nol, sistem menampilkan temuan saling meniadakan. Temuan tersebut tidak otomatis membuktikan pembatalan atau menghapus sisa alokasinya. Jurnal berbeda atau tanggal berbeda tidak digabungkan menjadi pembalikan tanpa bukti.

Pada bukti SMA Testing yang tersimpan: Oktober mempunyai259mutasi bank dan285baris GL;223masing-masing sudah teralokasi final. Mutasi neto kedua sisi−Rp32.109.385, sehingga selisih netoRp0. Namun bruto masuk dan keluar SAP masing-masing lebih besarRp9.723.934;36mutasi bank dan62baris GL masih terbuka. Saldo akhir bankRp64.154.337,38; saldo GL historis belum terbukti. Data ini berasal dari snapshot yang ada, bukan saldo SAP live hari ini atau sertifikasi seluruh buku besar perusahaan.

Tulisan **Neto seimbang** menjelaskan mutasi periode. Rekonsiliasi belum boleh dianggap selesai hanya karena tulisan tersebut. Bukti saldo awal/riwayat GL dan seluruh exception masih harus terpenuhi. Koreksi data SAP dilakukan melalui proses SAP yang berwenang; FAROS hanya membaca ulang sumber dan menguji bukti.

Header saat ini menunjukkan223Matched,36Perlu Review dan0Unmatched. Perlu Review mempunyai kandidat tetapi belum aman diselesaikan; Unmatched berarti tidak ada kandidat yang dapat diandalkan. Jadi36sisa alokasi bank tidak otomatis sama dengan36Unmatched.62sisa GL adalah jumlah baris jurnal, bukan jumlah mutasi bank.


## Ringkasan saldo perusahaan dan rekening (22 November 2026)

Buka Rekonsiliasi Bank ? Bank-to-GL, pilih sumber global, rekening dan snapshot. Di atas empat kartu perbandingan terdapat **Posisi Saldo Perusahaan**: total rekening, total GL terkait, selisih, lalu tabel rekening bank dan COA yang dipetakan. Ringkasan mencakup semua rekening aktif pada perusahaan/sumber/environment snapshot terpilih, bukan hanya rekening pada filter. Untuk perusahaan lain, ganti konteks sumber global; tidak ada penggabungan antar-CompanyDB atau mata uang. Nomor rekening selalu disamarkan.

Tanggal saldo mengikuti akhir rekening koran yang sedang dibandingkan. Jika tidak ada perbandingan, gunakan cut-off snapshot yang terlihat pada panel. Bank hanya menggunakan rekening koran approved yang berakhir tepat pada tanggal saldo. Tanggal berbeda tidak dibawa maju secara diam-diam. Saldo GL memerlukan riwayat jurnal lengkap terverifikasi pada tanggal yang sama. Pembayaran/IP/OP/invoice tidak ditambahkan kembali ke saldo GL.

**Belum lengkap** berarti setidaknya satu rekening/COA belum memiliki bukti; lihat jumlah cakupan dan subtotal yang tersedia. Itu bukan saldo nol. COA bersama ditampilkan per rekening tetapi dihitung satu kali pada total GL; selisih per rekening dengan COA bersama tidak disimpulkan. Jika panel menyiapkan bukti GL di latar belakang, tunggu worker reconciliation dan pilih **Periksa kembali**.

SMA/source1/Testing per31Oktober2026: 1 dari2rekening memiliki saldo approved, subtotal Rp64.154.337,38. Rekening berakhiran2133 belum memiliki rekening koran approved pada tanggal tersebut. Kedua saldo GL historis belum terbukti; snapshot aktivitas September?November tidak menyediakan jurnal lengkap sejak2020. Perlu rekening koran approved untuk rekening kedua dan bukti historis GL lengkap sebelum total perusahaan dapat dinyatakan lengkap. Tidak perlu submit/approval tambahan hanya untuk melihat panel.


### Pembaruan tampilan saldo tersedia (22 November 2026)

Sesuai arahan pengguna, saldo yang sudah tersedia selalu menjadi angka utama: **Saldo rekening tersedia** dan **Saldo GL tersedia** ketika sebagian bukti belum lengkap. Angka ini merupakan penjumlahan saldo yang tersedia pada tanggal/mata uang yang sama; lihat jumlah cakupan dan keterangan sebagian saldo. Jika seluruh rekening/COA lengkap, judul menjadi Total saldo. Saldo nol yang terbukti tetap0; bila tidak ada bukti sama sekali, tampil Belum tersedia. Selisih total tetap menunggu kedua sisi lengkap agar kelompok rekening yang berbeda tidak dibandingkan. Untuk SMA angka utama bank adalah Rp64.154.337,38 meski rekening2133 belum tersedia. Muat ulang Bank-to-GL untuk melihat perubahan; tidak perlu approve ulang.


## Bank GL opening evidence correction - 22 November 2026

See [balance sync guide](bank-gl-balance-sync.md) and [evidence architecture](../architecture/bank-gl-opening-evidence.md). Verified actual SMA GL5454 is Rp64.154.337,38, GL2133 Rp7.183.970,27, total Rp71.338.307,65. Same-date bank5454 agrees, paired difference Rp0. Available paired difference now appears with1/2coverage even though whole-company bank total/difference remain incomplete. Earlier blanket notes withholding every difference until all accounts complete are superseded only for this explicitly paired display. Original approved statement does not need approval again; no matching/Working Capital approval is inferred.
