## Bank Difference pada Dashboard Keuangan

Dashboard menampilkan pasangan saldo bank dan GL pada tanggal saldo approved terbaru yang tersedia dalam perusahaan/sumber/mata uang terpilih, paling lambat cutoff yang diminta. Tanggal saldo sebenarnya ditampilkan di kartu. Jika lebih lama, kartu menyebut saldo terakhir tersedia dan batas SAP. Contoh SMA: saldo per10Desember, batasSAP12Desember,4/4rekening, selisih-Rp5.000. Ini bukan bukti saldo12Desember.

Rekening yang belum memiliki pasangan pada tanggal yang sama tetap ditandai belum lengkap; angka yang tersedia menjadi subtotal. Klik Bank Difference untuk Bank-to-GL pada bukti statement yang sama. Untuk membuktikan saldo pada cutoff yang lebih baru, gunakan statement/bukti GL tanggal tersebut. Refresh Ctrl+F5 bila masih menampilkan versi lama; tidak perlu sync SAP ulang untuk perbedaan tanggal ini.

## Selisih mutasi seluruh rekening

Kartu Selisih Mutasi Neto Bank-GL mencakup semua rekening aktif pada perusahaan dan sumber SAP yang diterapkan. Rincian setiap bank/rekening, selisih, mata uang dan periode tampil di bawah empat kartu KPI; klik rekening untuk membuka perhitungan Bank-to-GL-nya. Tiga kartu Matched/Perlu Review/Unmatched tetap mengikuti rekening yang dipilih untuk matching.

Total hanya menggabungkan periode dan mata uang sama. Bukti belum lengkap tampil sebagai Belum tersedia dan total menjadi subtotal. Neto kecil dapat berasal dari selisih besar yang saling mengimbangi; baca total absolut dan setiap rekening. Total absolut adalah jumlah nilai absolut selisih per rekening, bukan kerugian atau biaya bank. Perbandingan rekening lain dimuat di latar belakang; halaman tetap dapat digunakan. Ctrl+F5 untuk versi tampilan terbaru.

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

See [balance sync guide](BANK_GL_BALANCE_SYNC.md) and [evidence architecture](../architecture/BANK_GL_OPENING_EVIDENCE.md). Verified actual SMA GL5454 is Rp64.154.337,38, GL2133 Rp7.183.970,27, total Rp71.338.307,65. Same-date bank5454 agrees, paired difference Rp0. Available paired difference now appears with1/2coverage even though whole-company bank total/difference remain incomplete. Earlier blanket notes withholding every difference until all accounts complete are superseded only for this explicitly paired display. Original approved statement does not need approval again; no matching/Working Capital approval is inferred.


## 12 Desember 2026 - membuka Bank-to-GL tanpa menunggu rebuild sumber

Buka **Rekonsiliasi Bank -> Bank-to-GL** pada perusahaan/sumber/rekening yang sudah diterapkan. Tab memakai hasil khusus baris GL yang telah diverifikasi, sehingga tidak perlu memuat katalog invoice/payment lengkap setiap membuka analisis. Perhitungan dan dasar approval tidak berubah.

Jika cache bukti belum tersedia, halaman menampilkan **Menyiapkan bukti Bank-to-GL di latar belakang** beserta indikator. Anda dapat berpindah tab; tidak perlu klik berulang atau melakukan sync SAP lagi. Worker rekonsiliasi existing menyiapkan bukti dari snapshot MySQL FAROS, bukan mengambil atau menulis dokumen SAP. Hasil analisis dan ringkasan saldo diperbarui lewat GET otomatis pada sumber/rekening/periode yang sama. Tidak ada persentase keberhasilan buatan.

Pemeriksaan otomatis dibatasi20kali, dengan jeda3detik dan timeout15detik per request. Jika koneksi atau worker belum siap, loader berhenti dan **Coba lagi** tersedia. Tombol ini hanya mengulang pembacaan tampilan. Jika sesi/sumber berubah, refresh halaman agar memakai sumber baru. Status pending berbeda dari rekening koran approved yang benar-benar belum ada; nilai hilang tidak diganti nol.

Administrator dapat memeriksa worker existing dengan `php artisan faros:reconciliation:work --env=local` pada runtime lokal yang sesuai. Gunakan launcher aplikasi/managed worker yang ada; jangan membuat proses duplikat, membersihkan cache/antrean global, atau memakai queue sync. Worker melayani `bank_matching,reconciliation_batches`. Setiap pembaruan kode worker dimuat melalui stop kooperatif setelah job aktif selesai.

Hasil ini mempercepat pembacaan tampilan; bukan sinkronisasi baru, matching/approval baru, atau sertifikasi SLA multiuser. Bukti perbaikan dan batasan: [BANK_GL_LATENCY_20261212.md](../reviews/BANK_GL_LATENCY_20261212.md).


## Saldo GL SMA Production - 12 Desember 2026

Sync jurnal periode menyediakan mutasi, tetapi belum otomatis membuktikan saldo awal historis. Pengambilan saldo awal kini mengikuti pengaturan SAP Production read-only yang sudah diaktifkan. Hanya pengguna dengan bank.match.view dan sap.sync.execute pada perusahaan yang sesuai dapat meminta proses ini. Server yang belum mengaktifkan Production tetap menolak.

Pada **Bank-to-GL -> Saldo awal GL dari SAP**, gunakan **Ambil Saldo GL dari SAP** jika bukti belum tersedia, atau **Coba Lagi** sesudah penyebab kegagalan diperbaiki. Sistem membaca COA dan riwayat jurnal melalui Service Layer GET, memeriksa kesesuaian dengan snapshot FAROS, dan menyimpan bukti terenkripsi bertanda tangan. Tidak ada posting atau approval keuangan SAP/FAROS dari tombol ini. Progres pengambilan belum sama dengan saldo terverifikasi.

Untuk saldo historis, sistem menghitung saldo awal dari sumber SAP yang sah dan seluruh mutasi yang diperlukan, kemudian menambahkan mutasi sampai tanggal perbandingan. Saldo rekening koran tidak digunakan untuk mengarang saldo GL. GL dan selisih baru muncul setelah bukti lengkap; kegagalan/ketidaklengkapan tetap ditampilkan jelas. Memori dibatasi dengan verifikasi bertahap, bukan menampung semua jurnal setahun atau menaikkan batas agar data lolos.

Riwayat bank approved dan angka bank yang sudah ada tetap tampil selama proses. Jika SAP berubah sejak snapshot, sistem menolak bukti yang tidak cocok dan meminta sync periode terbaru. Jangan menandai saldo CLEAN/verified secara manual. Proses pada sumber lain tidak boleh dihentikan atau antreannya dihapus untuk mempercepat satu permintaan.


Jika ada jurnal SAP baru setelah tanggal saldo yang dibandingkan, proses dapat memverifikasi tanggal historis yang dipilih secara khusus. Batas bukti ditampilkan, misalnya **sampai 2026-12-10**. Bukti ini berlaku sampai tanggal tersebut; tidak otomatis berlaku untuk tanggal12. Jurnal setelah tanggal10 tetap dibaca ketika diperlukan untuk menghitung balik saldo awal. Bila jurnal pada/sebelum tanggal10 berubah atau belum ada di snapshot, pemeriksaan tanggal10 tetap ditolak dan memerlukan sync baru. Saldo GL dan selisih yang tersedia bukan pernyataan bahwa rekonsiliasi/matching seluruh rekening sudah selesai.


## Membaca hasil yang berbeda antar panel (audit12Desember2026)

- **Selisih Mutasi Neto Bank–GL** di header dan detail adalah arus masuk dikurangi keluar pada satu rekening dan periode yang tertulis. Tautan mempertahankan cut-off SAP dan rekening koran yang sama.
- **Posisi Saldo Perusahaan** menjumlah rekening aktif pada perusahaan/sumber/tanggal yang sama, terpisah per mata uang. Angka perusahaan dapat berbeda dari detail satu rekening. Pilihan dokumen rekening terpilih kini digunakan sama oleh detail dan tabel perusahaan; rekening lain memakai dokumen approved terbaru pada tanggal tersebut.
- **Selisih saldo akhir = selisih saldo awal + selisih mutasi neto**. Tabel menampilkan ketiganya. Saldo awal yang terbukti tidak lagi diberi pesan seolah baseline hilang; bukti yang benar-benar hilang tetap belum terbukti.
- Neto0 dapat menyembunyikan selisih uang masuk/keluar yang saling mengimbangi. Peringatan ditampilkan; periksa arus bruto, analisis harian dan sisa alokasi. Matched sementara berbeda dari alokasi approved final.

Contoh aktual SMA10Desember: total selisih -Rp5.000 berasal dari empat rekening dengan selisih +Rp150juta,0,-Rp300.005.000,+Rp150juta. BCA2133 neto0, tetapi selisih uang masuk dan keluar masing-masingRp46.466.000. Kondisi ini perlu ditelusuri lewat bukti transaksi; sistem tidak membuat jurnal atau mengubah angka agar seimbang. Laporan audit: ../reviews/BANK_GL_CONSISTENCY_20261212.md.


<!-- BANK_MOVEMENT_VISUAL_20261213 -->
## Kartu rincian rekening ? 13 Desember 2026

Buka Bank pada mode operasional. Panel **Rincian Selisih Mutasi Neto Bank?GL** menampilkan nama bank/rekening, nominal, lalu mata uang dan periode pada setiap kartu. Klik kartu atau gunakan Tab lalu Enter untuk membuka Bank-to-GL dengan rekening dan bukti yang sama. Pada layar kecil kartu tersusun vertikal; daftar rekening panjang dapat digulir. Gunakan Ctrl+F5 bila tampilan lama masih tersimpan di browser.

Nominal negatif tetap menunjukkan arah selisih, bukan keputusan approval. **Belum tersedia** beserta alasan tetap ditampilkan tanpa tautan. Subtotal hanya mencakup mata uang dan periode yang sama; angka neto nol tidak menyatakan semua transaksi sudah direkonsiliasi.
<!-- /BANK_MOVEMENT_VISUAL_20261213 -->


## Faster all-account movement display ? 13 December2026
Open Rekonsiliasi Bank normally. Verified cached differences now appear on initial navigation for every active account in the selected company/SAPsource; each newly ready account appears while remaining evidence prepares. ?Subtotal tersedia? remains partial until all same-period/native-currency accounts are proven. Cold source validation still runs in the worker. Use Coba lagi after an explicit preparation/connection failure; refresh once with Ctrl+F5 to load the updated browser module. This does not run matching, approve finance, sync or write SAP. See reviews/BANK_MOVEMENT_SPEED_20261213.md for measurements and limits.
