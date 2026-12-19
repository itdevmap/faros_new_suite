# Rekonsiliasi Bank

**IMPLEMENTED** untuk matching, approval, reversal lokal dan handoff. Paritas penuh workflow SAP-first **PARTIALLY IMPLEMENTED**.

Input berupa approved statement, rekening terpetakan ke GL, dan snapshot SAP sesuai scope. Bank-to-GL menampilkan gross in/out, selisih neto, opening/closing bila terbukti, dan saldo belum dialokasikan kedua sisi. Daftar GL dapat membuka konteks kandidat di workbench Bank. Neto nol tidak membuktikan rekonsiliasi selesai.

Di **Bank-to-GL → Pasangan mutasi bank dan SAP GL**, setiap baris memperlihatkan mutasi dan jurnal terkait, tanggal serta nominal di kedua sisi, nominal pasangan dan status. **Matched** menunjukkan hasil auto-match yang didukung bukti dan cadangan aktif. **Alokasi final** menunjukkan alokasi yang sudah disetujui di FAROS. Jika hanya ada satu mutasi dan satu baris GL dengan tanggal, arah dan nominal sisa yang sama, pasangan terlihat sebagai **Kandidat · perlu review**. Tautan mutasi dan jurnal membuka bukti, kandidat dan tahapan tindak lanjut di **Matching**.

Ringkasan saldo dan daftar pasangan Bank-to-GL memakai proyeksi jurnal yang sama. Pada cache kosong, worker menyiapkan baris jurnal rekening terpilih serta ringkasan harian. Bukti rekening koran yang telah diperiksa dapat digunakan kembali dalam permintaan tampilan yang sama.

Urutan tab Rekonsiliasi Bank adalah **Matching**, **Bank-to-GL**, **Isu**, lalu **Laporan**. Halaman dibuka di Matching. Di **Bank-to-GL**, buka **Rekening & periode** untuk memilih rekening, snapshot, cut-off, atau rekening koran. Tombol **Transfer** membuka dialog draft antarbank atau antarcompany. Draft yang tersimpan membuka panel review di tab yang sama, dan riwayat kasus dapat dibuka melalui **Laporan**.

Daftar mutasi dan kandidat di **Matching**, tabel pasangan di **Bank-to-GL**, serta daftar temuan di **Isu** bergulir di dalam panel. Tombol halaman berada di luar area gulir. **Ringkasan Bank-to-GL** menggabungkan saldo akhir, selisih, saldo awal dan arus kas, serta jumlah baris dan nominal sisa alokasi pada Bank dan SAP GL. Status bukti saldo awal dan tindakan terkait tampil bila diperlukan. Gunakan **Konsolidasi Saldo Bank** untuk saldo lintas rekening atau **Isu** untuk menelusuri temuan.

Di **Matching**, kartu status dan status proses tetap terlihat di atas daftar mutasi. Buka **Rincian selisih mutasi neto Bank–GL** untuk melihat saldo mutasi neto per rekening dan cakupan pembandingnya. Saat ringkasan diperbarui di latar belakang, rincian yang sedang dibuka tetap terbuka.

Worker menyiapkan mutasi neto rekening aktif dari satu pemeriksaan snapshot SAP per sumber dan cut-off. Setiap rekening memakai mata uang dan bukti rekening korannya sendiri. Proyeksi jurnal harian dapat digunakan kembali selama identitas snapshot, rekening, dan baris sumber masih sesuai. Jumlah rekening yang punya bukti menunjukkan cakupan subtotal Bank–GL.

Gunakan pencarian dan filter status pada **Daftar Mutasi Bank**. **Rekening & snapshot** memuat pemilihan sumber bukti. Di detail mutasi, **Bukti dan referensi** membuka rincian snapshot dan tautan bukti rekening koran. Katalog dokumen mulai dimuat saat **Alokasi manual** dibuka atau saat kandidat dipilih untuk digunakan di draft. Menutup dan membuka kembali panel pada mutasi yang sama mempertahankan pilihan alokasi.

**Simpan Draft** mengirim revisi sumber aktif dan memverifikasi snapshot SAP satu kali. Validasi rekening, bukti dokumen, kapasitas, dan kewenangan tetap dilakukan di server. Jika sumber berubah saat formulir terbuka, muat ulang halaman sebelum menyimpan alokasi.

Kontrol halaman dan jumlah baris tersedia di bawah daftar mutasi. Untuk hasil **Matched**, gunakan **Terima Saran ke Draft** atau **Lepas cadangan** di detail mutasi sesuai izin. Setelah draft dibuat, gunakan **Buka Review & Approval** untuk melanjutkan kasus. Untuk kandidat yang memerlukan review manual, buka **Review rekomendasi ini** dan konfirmasi pemeriksaan bukti sebelum memilih **Buat draft review**.

Di **Matching**, buka **Periode** pada header dan pilih **Bulanan** atau **Rentang tanggal**. Daftar mutasi dan tiga kartu status mengikuti periode tersebut, termasuk kedua tanggal batas. **Sematkan periode** mempertahankan pilihan saat berpindah antara Matching, AR, dan AP, serta menjaga header terlihat saat digulir. **Lepas sematan** mengembalikan periode bawaan. Pemilihan otomatis mengutamakan snapshot yang mencakup seluruh rentang. Jika snapshot terbaru berakhir sebelum tanggal **Sampai**, FAROS menampilkan cakupan yang tersedia. Kartu selisih Bank–GL tetap menggunakan periode rekening koran yang terbukti dan menampilkan tanggal buktinya.

Klik tab **Matching** dari **Isu** untuk kembali ke rekening, periode dan snapshot Matching terakhir pada sumber global yang sama. Tautan mutasi dan jurnal di rincian temuan membuka periode bukti terkait tanpa memicu pencarian kandidat otomatis.

Pada environment produksi, persiapan bukti tampilan bank dijalankan lewat worker. Matching dan Bank-to-GL tetap bisa dibuka saat status persiapan tampil. Form transfer tersedia setelah sumber rekening dan cut-off terverifikasi, termasuk saat worker masih menyiapkan rincian GL.

Di **Rekonsiliasi Bank → Matching**, akun dengan izin membuat pencocokan dapat memilih **Cari Kandidat SAP** saat otomatisasi belum tersedia. Worker memproses rekening, snapshot, dan cut-off yang dipilih. Progres dan hasil muncul di tampilan Matching. Kandidat yang layak bisa diteruskan ke draft untuk review dan approval FAROS.

Kartu kandidat menampilkan jenis dan nomor dokumen, tanggal, jurnal, nominal, dan skor. Identitas mitra SAP berada di bawah ringkasan. Buka **Syarat kecocokan dan dokumen terkait** untuk memeriksa referensi dan hubungan invoice.

Jika beberapa mutasi bersaing untuk kandidat exact, Matching memeriksa seluruh pilihan yang memenuhi syarat dan memakai setiap sisa baris GL paling banyak satu kali. Mutasi dengan pilihan lebih sedikit didahulukan. Sistem dapat memindahkan pilihan dalam perencanaan agar lebih banyak mutasi tertutup dalam satu proses. Mutasi yang kehabisan pasangan tetap berstatus **Unmatched**. Pasangan yang dipilih berdasarkan kapasitas berstatus **Matched** dan dapat diajukan melalui review serta approval FAROS.

`FAROS_BANK_REFERENCE_SCORE_PREVIEW=true` menampilkan bobot referensi penuh sebagai poin sementara pada rincian kandidat. Contoh bobot 30 mengubah tampilan 60 menjadi 90 jika poin referensi tersimpan 0. Rincian tetap menampilkan total tersimpan. Status bukti, urutan rekomendasi, dan kelayakan mengikuti hasil yang diaudit. Ubah opsi ke `false` untuk kembali ke tampilan skor tersimpan.

Pengecualian referensi yang ditandatangani memberi bobot referensi penuh pada evaluasi baru, dengan hasil referensi asli tetap tercatat. Matching masih memeriksa cakupan tanggal, kapasitas, hubungan dokumen, dan keunikan kandidat. **Matched** pada hasil pencarian merupakan status pencocokan, dengan review dan approval FAROS pada tahap terpisah. Administrator dapat memulihkan pemeriksaan referensi dari banner pada tab Matching.

Pada 15 Desember 2026, pengecualian sementara diaktifkan pada runtime operasional dan opsi tampilan sementara dinonaktifkan. Audit konfigurasi `11c7a884-f527-4cac-9024-4da0d91f9d21`. Pencarian ulang rekening terkait hingga 10 Desember memproses 109 mutasi melalui run `a3c86a06-f970-4dd4-b4b7-b67f96698d92`. Dari 78 contoh dengan skor awal 60, seluruhnya memperoleh skor tersimpan 90 pada kandidat terkait. Sebanyak 39 menjadi Matched dan siap review, 36 menunggu cakupan data SAP yang lengkap, dan 3 tetap ambigu. Verifikasi integritas hasil dan 20 tes aturan lulus. Jumlah kasus, alokasi, dan approval sebelum serta sesudah pencarian sama.

Cakupan SAP untuk rekening terkait kemudian diperluas melalui sinkronisasi read-only 24 November–14 Desember 2026 dengan cut-off matching tetap 10 Desember. Snapshot `a610029e-c62e-41f9-9ffd-062c2bc7866b` memuat 3.082 record. Sebanyak 34 dari 36 mutasi tersebut langsung menjadi Matched. Dua lainnya memiliki masing-masing satu kandidat teratas yang layak dengan skor 90. Aturan pemilihan skor tertinggi yang sudah tersedia diaktifkan pada sumber 1 dengan ambang 90 dan dicatat pada audit `211cb114-1437-4c4d-bdae-e3be0ad5de7b`. Run `44905ca8-6f3f-4fda-a053-2a60eb975778` memproses 109 mutasi. Seluruh 36 mutasi yang sebelumnya tertahan cakupan kini berstatus Matched dan siap direview. Jumlah kasus, alokasi, dan approval tetap sama.

Tab **Temuan** menampilkan mutasi yang sudah cocok penuh dengan jurnal SAP dan memiliki relasi terbukti ke invoice AR/AP berstatus **Open**. Satu baris berisi satu mutasi, jurnal terkait, dan invoice yang outstanding SAP positifnya sama persis dengan nominal mutasi tersebut. Perbandingan memakai nilai tiap mutasi dan tiap invoice dengan presisi desimal.

Pilih rekening, rentang tanggal, dan **Invoice** AR atau AP bila ingin menyaring hasil. **Periode tersedia** memilih periode rekening koran yang tercakup snapshot SAP.

Temuan memeriksa mutasi bank yang sudah cocok penuh pada periode pilihan. Saat ada mutasi yang berpotensi menghasilkan temuan, worker tampilan menyiapkan bukti snapshot dan analisis AR/AP yang diperlukan. Permintaan pembaruan menunggu pekerjaan yang sedang mengantre atau berjalan. Hasil muncul otomatis untuk rekening, rentang, dan filter invoice yang dipilih. Tombol **Muat ulang temuan** tersedia jika pembaruan otomatis terhenti.

Temuan dapat memakai kembali bukti snapshot yang sudah diperiksa saat menyiapkan tampilan Matching atau Bank-to-GL, selama rekening dan publikasi SAP sama. Sistem tetap memeriksa identitas sumber, cakupan tanggal, perubahan baris, dan izin pengguna sebelum menampilkan hasil.

Tabel menampilkan outstanding SAP pada tanggal snapshot. **Lihat Detail** memuat total invoice, nominal yang telah diterapkan di SAP, bukti relasi, dan outstanding Rekon AR/AP pada akhir periode jika tersedia. Selisih SAP dan Rekon hanya dihitung untuk saldo terverifikasi pada tanggal yang sama. Invoice Open dengan saldo SAP nol atau saldo yang belum terverifikasi diringkas di bawah tabel. Tautan lama dengan parameter Selisih & Issue atau Isu tetap membuka Temuan.

Temuan membaca hasil matching aktif pada snapshot SAP yang sama, termasuk hasil analisis yang dijalankan dengan cut-off lebih baru dari rentang mutasi. Penelusuran dokumen dan analisis AR/AP hanya berjalan untuk jurnal yang terkait dengan mutasi yang sudah cocok penuh dan modul invoice yang dipilih. Tanggal mutasi, jurnal, dan aplikasi invoice tetap diperiksa terhadap periode pilihan. Saat hasil kosong, ringkasan menampilkan 0 temuan dan keterangan singkat untuk filter yang dipilih.

**Pencocokan grup.** Beberapa mutasi dengan pengirim dan tanggal yang sama dapat cocok ke satu baris bank GL jika nominal masing-masing sama dengan komponen pada jurnal atau aplikasi pembayaran SAP. Satu debit dapat cocok ke jurnal pokok dan jurnal biaya ketika kedua uraian SAP dan uraian bank membuktikan pihak yang sama. Sistem mencocokkan nominal penuh, memakai kapasitas setiap baris sekali, dan menahan opsi bersaing untuk review. Grup dengan komponen bank yang sama tetap ditampilkan sebagai grup, tanpa mengikat invoice ke mutasi individual saat bukti hanya cukup untuk grup.

**Aturan Matching.** Buka **Rekonsiliasi Bank → Matching → Aturan Matching** setelah memilih sumber SAP. Setiap sumber memakai profil global sampai versi khusus dipublikasikan. Administrator dapat menyusun draft bobot, rentang tanggal pencarian 0–7 hari, dan strategi grup yang aktif. Approver sumber yang berbeda dari pembuat draft dapat memublikasikannya. Pencarian baru memakai profil aktif, dan setiap run menyimpan aturan yang dipakai untuk menjaga keterlacakan hasil serta eksekusi antrean. Format pengenalan bukti berada di konfigurasi global `config/bank_matching.php`.

**Auto Matched** mencadangkan seluruh grup dalam satu transaksi FAROS. Cadangan otomatis yang belum menjadi kasus bisa dikoreksi bersama pasangan penggantinya jika bukti biaya bank mendukung. Saat pengguna menerima grup, satu draft mencakup semua mutasi dan baris GL. Review dan approval tetap menjalankan alur FAROS yang berlaku.

Untuk satu pembayaran afiliasi yang tercatat sebagai beberapa debit, Matching dapat mencadangkan debit berurutan pada rekening koran dan tanggal yang sama. Penerima harus terbukti dan jumlah debit harus menutup seluruh nominal pembayaran. Nilai masing-masing debit diambil dari rekening koran. Kode afiliasi pada uraian SAP harus memiliki bukti nama unik dari histori pembayaran dan master pemasok dalam snapshot yang sama. Kandidat bersaing, cadangan pihak lain, dan alokasi final diperiksa sebelum grup dicadangkan.

Untuk pembayaran kartu melalui BI-FAST, FAROS dapat menggabungkan debit dan biaya admin yang memiliki tujuan identik. Biaya admin harus sudah terhubung ke jurnal SAP dengan penerbit dan empat digit terakhir kartu yang sama dengan jurnal-jurnal pokok. Semua komponen harus memiliki tanggal dan arah yang sama. Jumlah pokok serta biaya masing-masing harus sama dengan mutasi yang dicadangkan.

Untuk transfer klaim melalui pemasok SAP **Cash**, FAROS dapat mengambil bukti penerima dari keterangan tujuan transfer pada invoice AP jasa yang dirujuk OP. Nama penerima harus cocok penuh dengan ujung uraian mutasi, tanggal harus sama, dan nominal OP, alokasi invoice, serta baris GL harus cocok penuh. Hak akses, aturan referensi, dan pemeriksaan kapasitas tetap berlaku. Bukti ini menghasilkan cadangan untuk review dan approval FAROS.

Untuk transfer keluar yang dicatat langsung ke akun GL, FAROS dapat membuktikan penerima melalui uraian jurnal saat nominal dan tanggal bank serta SAP sama persis. Biaya BI-FAST perlu penanda biaya pada kedua sumber serta nama penerima yang terbukti. Klaim perjalanan dinas perlu nama penerima dan tujuan yang sama. Jika jurnal hanya memuat nama belakang, nama tersebut harus tunggal di katalog sumber dan kedua uraian harus memuat tanggal perjalanan yang sama. Bukti ini tetap mengikuti aturan referensi, validasi pembatalan, kapasitas, review, dan approval.

| Jalur | Perilaku |
|---|---|
| Matching | Exact, partial, multi-allocation dan group proposal tunduk pada evidence, arah, currency, cutoff dan kapasitas. IP/OP dan baris jurnal terkait memakai satu cash leg |
| Review dan approval | Evidence divalidasi ulang. Approval menyimpan snapshot dan alokasi FAROS |
| Dismiss dan reversal | Dismiss melepas rekomendasi yang belum final. Reversal final memakai workflow Bank dengan evidence, audit dan kapasitas efektif |
| Handoff | `POST /bank/handoffs` menyampaikan konteks mutasi ke AR/AP. Detail invoice, pembayaran dan approval mengikuti domain tujuan |
| Transfer, biaya dan kartu | Transfer menautkan dua sisi yang terbukti. Kategori GL lawan dapat membantu klasifikasi biaya, bunga dan refund. Evidence kartu memerlukan proof tersendiri |

Sumber [BankReconciliation](../../faros-app/app/Services/Reconciliation/BankReconciliation.php), [BankCandidateGraph](../../faros-app/app/Services/Reconciliation/BankCandidateGraph.php), [BankAllocationReversal](../../faros-app/app/Services/Reconciliation/BankAllocationReversal.php), [BankDocumentHandoff](../../faros-app/app/Services/Reconciliation/BankDocumentHandoff.php). Lihat [workflow](../business-process/reconciliation-workflow.md). Lihat juga [layout dan pengujian keenam tab](../ui-ux/bank-workspace-refactor.md).
